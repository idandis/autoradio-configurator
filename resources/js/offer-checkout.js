import '../css/app.css';
import './bootstrap';
import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import Checkout from './pages/ItalianCheckout/Checkout.vue';
import Payment from './pages/ItalianCheckout/Payment.vue';
import Confirmation from './pages/ItalianCheckout/Confirmation.vue';

import ItalianHome from './pages/ItalianHome.vue';

const pages = {
    ItalianHome,
    'ItalianCheckout/Checkout': Checkout,
    'ItalianCheckout/Payment': Payment,
    'ItalianCheckout/Confirmation': Confirmation,
};

createInertiaApp({
    resolve: name => pages[name],
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
});
