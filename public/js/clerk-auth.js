// Clerk sign-in for the login / sign-up / password re-confirmation pages.
// Loads Clerk's script, lets the person sign in, then trades the Clerk session for a normal e-Mudra login.
(() => {
    const root = document.getElementById('clerk-auth');
    if (!root) return;

    const { host, key, intent = 'login', mode = 'signin', signedOut } = root.dataset;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const box = root.querySelector('[data-clerk-box]');
    const note = root.querySelector('[data-clerk-note]');
    const say = (text) => { note.textContent = text || ''; note.hidden = !text; };
    let initialSession = null;
    let busy = false;

    const exchange = async (session) => {
        if (busy) return;
        busy = true;
        say('Signing you in…');
        try {
            const token = await session.getToken({ skipCache: true });
            const response = await fetch(root.dataset.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ token, intent }),
            });
            const data = await response.json().catch(() => ({}));
            if (response.ok && data.redirect) {
                window.location.href = data.redirect;
                return;
            }
            say(data.message || 'Sign-in failed. Please try again.');
        } catch (e) {
            say('Sign-in failed. Please check your connection and try again.');
        }
        busy = false;
    };

    const mountForm = (clerk, which) => {
        box.replaceChildren();
        const holder = document.createElement('div');
        box.appendChild(holder);
        const options = { routing: 'virtual' };
        which === 'signup' ? clerk.mountSignUp(holder, options) : clerk.mountSignIn(holder, options);
        root.querySelectorAll('[data-clerk-switch]').forEach((b) => { b.hidden = b.dataset.clerkSwitch === which; });
    };

    const start = async () => {
        const clerk = window.Clerk;
        await clerk.load({ ui: { ClerkUI: window.__internal_ClerkUICtor } });

        // Came here by logging out: end the Clerk session too, otherwise it would sign straight back in.
        if (signedOut && clerk.user) await clerk.signOut();

        initialSession = clerk.session?.id || null;
        root.querySelector('[data-clerk-loading]')?.remove();

        if (clerk.session && clerk.user) {
            const email = clerk.user.primaryEmailAddress?.emailAddress || 'your Clerk account';
            box.innerHTML = '';
            const go = document.createElement('button');
            go.type = 'button';
            go.className = 'btn btn-primary w-full py-2.5';
            go.textContent = 'Continue as ' + email;
            go.onclick = () => exchange(clerk.session);
            const other = document.createElement('button');
            other.type = 'button';
            other.className = 'mt-3 w-full text-sm font-semibold text-brand-600 hover:text-brand-700';
            other.textContent = 'Use a different account';
            other.onclick = async () => { await clerk.signOut(); initialSession = null; mountForm(clerk, mode); };
            box.append(go, other);
        } else {
            mountForm(clerk, mode);
        }

        // Only a sign-in made on this page signs in here; an old Clerk session needs the button above.
        clerk.addListener(({ session }) => {
            if (session && session.id !== initialSession) exchange(session);
        });

        root.querySelectorAll('[data-clerk-switch]').forEach((b) => {
            b.onclick = () => mountForm(clerk, b.dataset.clerkSwitch);
        });
    };

    const fail = () => {
        root.querySelector('[data-clerk-loading]')?.remove();
        say('Clerk sign-in is unavailable right now. Please try again in a moment.');
    };
    const load = (src, attrs = {}) => new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.async = true;
        script.crossOrigin = 'anonymous';
        Object.entries(attrs).forEach(([k, v]) => script.setAttribute(k, v));
        script.src = src;
        script.onload = resolve;
        script.onerror = reject;
        document.head.appendChild(script);
    });

    // Clerk Core 3: the sign-in screens (ui) and the core script are separate files.
    load(`https://${host}/npm/@clerk/ui@1/dist/ui.browser.js`)
        .then(() => load(`https://${host}/npm/@clerk/clerk-js@6/dist/clerk.browser.js`, { 'data-clerk-publishable-key': key }))
        .then(() => start())
        .catch(fail);
})();
