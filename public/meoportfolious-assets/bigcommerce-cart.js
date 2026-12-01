(function () {
    var API_URL = 'https://manual-improper-cottage.ngrok-free.dev/api/bigcommerce/cart';
    var STORAGE_KEY = 'meoportfolious_shop_session_id';
    var UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

    var shopSessionIdFromUrl = new URLSearchParams(window.location.search).get('shop_session_id');

    if (shopSessionIdFromUrl && UUID.test(shopSessionIdFromUrl)) {
        sessionStorage.setItem(STORAGE_KEY, shopSessionIdFromUrl);
    }

    var shopSessionId = sessionStorage.getItem(STORAGE_KEY);

    if (!shopSessionId) {
        return;
    }

    var linkedCartId = null;
    var intervalId = null;

    function linkCart() {
        fetch('/api/storefront/carts', { credentials: 'same-origin' })
            .then(function (response) {
                return response.ok ? response.json() : [];
            })
            .then(function (carts) {
                var cartId = carts[0] && carts[0].id;

                if (!cartId || cartId === linkedCartId) {
                    return;
                }

                return fetch(API_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'ngrok-skip-browser-warning': 'true',
                    },
                    body: JSON.stringify({ shop_session_id: shopSessionId, cart_id: cartId }),
                }).then(function (response) {
                    if (response.ok) {
                        linkedCartId = cartId;
                    } else if (response.status === 404 || response.status === 422) {
                        clearInterval(intervalId);
                    }
                });
            })
            .catch(function () {});
    }

    linkCart();
    intervalId = setInterval(linkCart, 3000);
})();
