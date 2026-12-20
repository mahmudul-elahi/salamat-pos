import {createI18n} from 'vue-i18n';

import en from '@/i18n/locales/en.json';
import bn from '@/i18n/locales/bn.json';

const supported = ['en', 'bn'];
const saved = localStorage.getItem('lang');
const locale = supported.includes(saved) ? saved : 'en';
document.documentElement.lang = locale;

const i18n = createI18n({
    legacy: false,
    locale,
    messages: {en, bn},
    fallbackLocale: 'en',
});


export default i18n;
