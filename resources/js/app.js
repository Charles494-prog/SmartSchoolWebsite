import Alpine from 'alpinejs';
import morph from '@alpinejs/morph';
import { Html5Qrcode } from 'html5-qrcode';
import bookstore from './bookstore';
import cardOutline from './card-outline';
import guidePage from './guide';
import { initCombobox } from './combobox';
import { initAjaxForms } from './ajax-forms';
import { initConnection } from './connection';
import { initIdempotency } from './idempotency';
import { initOutbox } from './outbox';
import { initSetupWizard } from './setup-wizard';
import { initDialog } from './dialog';
import './live-chat';

window.Alpine = Alpine;
window.Html5Qrcode = Html5Qrcode;

Alpine.store('bell', { count: 0 });
Alpine.store('theme', {
    dark: document.documentElement.classList.contains('dark'),
    toggle() {
        this.dark = !this.dark;
        localStorage.theme = this.dark ? 'dark' : 'light';
        document.documentElement.classList.toggle('dark', this.dark);
    },
});
Alpine.plugin(morph);
// Dialog first: its capture-phase submit handler must run before the others.
initDialog();
initConnection(Alpine);
// Order matters: the one-time key is added before the offline queue copies the form.
initIdempotency();
initOutbox(Alpine);
Alpine.data('bookstore', bookstore);
Alpine.data('cardOutline', cardOutline);
Alpine.data('guidePage', guidePage);
initSetupWizard(Alpine);
Alpine.start();
// After Alpine renders x-for rows, long dropdowns get type-to-filter.
queueMicrotask(() => initCombobox());
initAjaxForms();
