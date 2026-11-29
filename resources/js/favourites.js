/*
 * Favourites (the heart on cards and in the header).
 * The list is read from /favoritos/ids in the browser, so hearts are right on cached pages too.
 * Without JavaScript the heart is a plain form that posts and goes back.
 */
const json = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

export function favouritesStore(Alpine) {
    Alpine.store('fav', {
        ids: [],
        count: 0,
        loaded: false,
        idsUrl: '',

        has(ulid) {
            return this.ids.includes(ulid);
        },

        /** Loads the list once per page (called by the header link). */
        async ensure(idsUrl) {
            this.idsUrl = idsUrl;
            if (this.loaded) return;
            this.loaded = true;
            try {
                const res = await fetch(idsUrl, { headers: json, credentials: 'same-origin' });
                if (res.ok) {
                    const data = await res.json();
                    this.ids = data.ids;
                    this.count = data.count;
                }
            } catch {
                this.loaded = false;
            }
        },

        async toggle(ulid, form) {
            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: json,
                    credentials: 'same-origin',
                });
                if (!res.ok) throw new Error(String(res.status));
                const data = await res.json();
                this.ids = data.favourite ? [ulid, ...this.ids.filter((i) => i !== ulid)] : this.ids.filter((i) => i !== ulid);
                this.count = data.count;
            } catch {
                // Expired session (419), rate limit, network…: let the server do it the classic way.
                form.submit();
            }
        },
    });
}
