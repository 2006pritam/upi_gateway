<?php

namespace App\Services\Clerk;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Minimal Clerk integration: checks the session token the browser got from Clerk
 * (RS256 JWT, signed with the instance's public key) and reads the user's profile.
 */
class ClerkClient
{
    public function enabled(): bool
    {
        return $this->publishableKey() !== '' && (string) config('services.clerk.secret_key') !== '' && $this->frontendHost() !== null;
    }

    public function publishableKey(): string
    {
        return (string) config('services.clerk.publishable_key');
    }

    /** The Clerk "frontend API" host, which is encoded inside the publishable key. */
    public function frontendHost(): ?string
    {
        $parts = explode('_', $this->publishableKey(), 3);
        $decoded = isset($parts[2]) ? base64_decode($parts[2], true) : false;
        $host = $decoded === false ? '' : rtrim($decoded, '$');

        return preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $host) ? strtolower($host) : null;
    }

    /**
     * @return array{sub: string, ...}
     *
     * @throws RuntimeException when the token is not valid
     */
    public function verify(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Malformed token.');
        }

        $header = $this->json($parts[0]);
        $claims = $this->json($parts[1]);
        $signature = $this->b64($parts[2]);

        if (($header['alg'] ?? null) !== 'RS256' || empty($header['kid'])) {
            throw new RuntimeException('Unsupported token.');
        }

        $pem = $this->publicKey((string) $header['kid']);
        if (openssl_verify($parts[0].'.'.$parts[1], $signature, $pem, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Bad signature.');
        }

        $now = time();
        $leeway = 10;
        if (! isset($claims['exp'], $claims['sub']) || $claims['exp'] + $leeway < $now) {
            throw new RuntimeException('Token expired.');
        }
        if (isset($claims['nbf']) && $claims['nbf'] - $leeway > $now) {
            throw new RuntimeException('Token not yet valid.');
        }
        if (($claims['iss'] ?? null) !== 'https://'.$this->frontendHost()) {
            throw new RuntimeException('Wrong issuer.');
        }
        if (! empty($claims['azp']) && ! $this->originAllowed((string) $claims['azp'])) {
            throw new RuntimeException('Wrong origin.');
        }

        return $claims;
    }

    /**
     * Clerk's profile of the signed-in user: verified e-mail and name.
     *
     * @return array{id: string, email: string, name: string}
     */
    public function profile(string $userId): array
    {
        $response = Http::withToken((string) config('services.clerk.secret_key'))
            ->acceptJson()->timeout(10)
            ->get('https://api.clerk.com/v1/users/'.rawurlencode($userId));

        if (! $response->successful()) {
            throw new RuntimeException('Could not read the Clerk user.');
        }

        $user = $response->json();
        $primary = collect($user['email_addresses'] ?? [])->firstWhere('id', $user['primary_email_address_id'] ?? null);
        if (! $primary || ($primary['verification']['status'] ?? null) !== 'verified' || empty($primary['email_address'])) {
            throw new RuntimeException('The Clerk e-mail address is not verified.');
        }

        $name = trim(($user['first_name'] ?? '').' '.($user['last_name'] ?? ''));

        return [
            'id' => (string) $user['id'],
            'email' => strtolower((string) $primary['email_address']),
            'name' => $name !== '' ? $name : (string) strstr($primary['email_address'], '@', true),
        ];
    }

    /** Pages that may start a sign-in: this app's own address(es). */
    private function originAllowed(string $origin): bool
    {
        $allowed = array_filter([rtrim((string) config('app.url'), '/'), ...(array) config('services.clerk.allowed_origins', [])]);
        $host = parse_url($origin, PHP_URL_HOST);
        if ($host !== null && strcasecmp($host, request()->getHost()) === 0) {
            return true; // the page that started the sign-in is the site being used
        }

        foreach ($allowed as $url) {
            if (rtrim($url, '/') === rtrim($origin, '/') || ($host !== null && parse_url($url, PHP_URL_HOST) === $host)) {
                return true;
            }
        }

        return false;
    }

    private function publicKey(string $kid): string
    {
        foreach ([false, true] as $refresh) {
            $keys = $this->jwks($refresh);
            foreach ($keys as $jwk) {
                if (($jwk['kid'] ?? null) === $kid && ($jwk['kty'] ?? null) === 'RSA' && isset($jwk['n'], $jwk['e'])) {
                    return $this->pem($this->b64($jwk['n']), $this->b64($jwk['e']));
                }
            }
        }

        throw new RuntimeException('Unknown signing key.');
    }

    /** @return list<array<string, string>> */
    private function jwks(bool $refresh): array
    {
        $key = 'clerk:jwks:'.$this->frontendHost();
        if ($refresh) {
            // A new key id means Clerk rotated its keys; look again, but not on every bad token.
            if (! Cache::add($key.':refresh', 1, 60)) {
                return Cache::get($key, []);
            }
            Cache::forget($key);
        }

        return Cache::remember($key, 3600, function () {
            $response = Http::acceptJson()->timeout(10)->get('https://'.$this->frontendHost().'/.well-known/jwks.json');
            if (! $response->successful()) {
                throw new RuntimeException('Could not load the Clerk signing keys.');
            }

            return (array) ($response->json('keys') ?? []);
        });
    }

    private function pem(string $n, string $e): string
    {
        $int = fn (string $bin) => "\x02".$this->len(strlen($bin) + (ord($bin[0]) > 127 ? 1 : 0)).(ord($bin[0]) > 127 ? "\x00" : '').$bin;
        $rsaKey = "\x30".$this->len(strlen($int($n)) + strlen($int($e))).$int($n).$int($e);
        $bitString = "\x03".$this->len(strlen($rsaKey) + 1)."\x00".$rsaKey;
        $algorithm = hex2bin('300d06092a864886f70d0101010500');
        $spki = "\x30".$this->len(strlen($algorithm) + strlen($bitString)).$algorithm.$bitString;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private function len(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }
        $bytes = ltrim(pack('N', $length), "\x00");

        return chr(0x80 | strlen($bytes)).$bytes;
    }

    private function b64(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);
        if ($decoded === false || $decoded === '') {
            throw new RuntimeException('Malformed token.');
        }

        return $decoded;
    }

    /** @return array<string, mixed> */
    private function json(string $segment): array
    {
        $data = json_decode($this->b64($segment), true);
        if (! is_array($data)) {
            throw new RuntimeException('Malformed token.');
        }

        return $data;
    }
}
