/*
 * Quick view (STORE-05): a modal on product cards with photo, price, options and "add to cart".
 * The fragment is fetched from the server when the button is pressed, so cached pages stay light.
 * Without JavaScript the button is a normal link to the product page.
 */
export function quickViewStore(Alpine) {
    Alpine.store('quick', {
        open: false,
        loading: false,
        html: '',
        error: false,
        opener: null,

        async show(url, opener = null) {
            this.opener = opener;
            this.open = true;
            this.loading = true;
            this.error = false;
            this.html = '';
            try {
                const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                if (!res.ok) throw new Error(String(res.status));
                this.html = await res.text();
            } catch {
                this.error = true;
            } finally {
                this.loading = false;
            }
        },

        close() {
            this.open = false;
            this.html = '';
            this.opener?.focus();
        },
    });
}
