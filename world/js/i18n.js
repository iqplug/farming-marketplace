/* Interface languages. Chat stays exactly as people type it. Translations other than English and French are drafts
   and should be checked by native speakers before launch (see docs/WORLD.md). */
(() => {
'use strict';
const FW = window.FW;
const K = ['find', 'map', 'avatar', 'controls', 'chat', 'live', 'saver', 'list2d', 'language', 'hide', 'signin', 'justYou', 'here', 'say', 'signinChat', 'send', 'addCart', 'ask', 'directions', 'share'];
const L = {
  en:  ['Find produce', 'Map', 'Avatar', 'Controls', 'Chat', 'Live market', 'Data saver', 'Simple list (no 3D)', 'Language', 'Hide interface', 'Sign in', 'Just you here', 'here', 'Say something…', 'Sign in to chat', 'Send', 'Add to cart', 'Ask seller', 'Directions', 'Share'],
  pcm: ['Find wetin you wan buy', 'Map', 'My body', 'How to waka', 'Gist', 'Market dey hot', 'Save data', 'Simple list (no 3D)', 'Language', 'Hide everything', 'Enter', 'Na only you dey here', 'dey here', 'Talk something…', 'Enter make you fit talk', 'Send am', 'Put am for basket', 'Ask di seller', 'Show me road', 'Share am'],
  yo:  ['Wá ọjà', 'Máàpù', 'Ìrísí mi', 'Àwọn ìdarí', 'Ìjíròrò', 'Ọjà lọ́wọ́lọ́wọ́', 'Ìpamọ́ dátà', 'Àtòjọ rírọrùn (láìsí 3D)', 'Èdè', 'Fi ojú-ìwé pamọ́', 'Wọlé', 'Ìwọ nìkan ló wà níbí', 'wà níbí', 'Sọ nǹkan…', 'Wọlé láti sọ̀rọ̀', 'Fi ránṣẹ́', 'Fi sínú agbọ̀n', 'Bi olùtajà', 'Ọ̀nà', 'Pín'],
  ha:  ['Nemi kaya', 'Taswira', 'Siffata', 'Sarrafawa', 'Hira', 'Kasuwa kai tsaye', 'Tattalin data', 'Jeri mai sauƙi (babu 3D)', 'Harshe', 'Ɓoye allo', 'Shiga', 'Kai kaɗai ne a nan', 'suna nan', 'Faɗi wani abu…', 'Shiga don yin hira', 'Aika', 'Saka a kwando', 'Tambayi mai sayarwa', 'Hanya', 'Raba'],
  ig:  ['Chọọ ngwaahịa', 'Maapụ', 'Ọdịdị m', 'Njikwa', 'Mkparịta ụka', 'Ahịa ugbu a', 'Chekwaa data', 'Ndepụta dị mfe (enweghị 3D)', 'Asụsụ', 'Zoo ihu ngosi', 'Banye', 'Naanị gị nọ ebe a', 'nọ ebe a', 'Kwuo ihe…', 'Banye ka ị kparịta ụka', 'Ziga', 'Tinye na nkata', 'Jụọ onye na-ere', 'Ụzọ', 'Kesaa'],
  fr:  ['Trouver des produits', 'Carte', 'Avatar', 'Commandes', 'Discussion', 'Marché en direct', 'Économiseur de données', 'Liste simple (sans 3D)', 'Langue', "Masquer l'interface", 'Se connecter', 'Vous êtes seul ici', 'ici', 'Dites quelque chose…', 'Connectez-vous pour discuter', 'Envoyer', 'Ajouter au panier', 'Demander au vendeur', 'Itinéraire', 'Partager'],
  sw:  ['Tafuta mazao', 'Ramani', 'Avatar', 'Vidhibiti', 'Gumzo', 'Soko moja kwa moja', 'Kuokoa data', 'Orodha rahisi (bila 3D)', 'Lugha', 'Ficha skrini', 'Ingia', 'Uko peke yako hapa', 'wako hapa', 'Sema kitu…', 'Ingia ili kuzungumza', 'Tuma', 'Weka kwenye kikapu', 'Muulize muuzaji', 'Maelekezo', 'Shiriki'],
};
const NAMES = { en: 'English', pcm: 'Pidgin', yo: 'Yorùbá', ha: 'Hausa', ig: 'Igbo', fr: 'Français', sw: 'Kiswahili' };
let lang = 'en'; try { lang = localStorage.getItem('fw.lang') || ((navigator.language || 'en').slice(0, 2) === 'fr' ? 'fr' : (navigator.language || '').slice(0, 2) === 'sw' ? 'sw' : 'en'); } catch (_) {}
if (!L[lang]) lang = 'en';
const t = (k) => { const i = K.indexOf(k); return i < 0 ? k : (L[lang][i] || L.en[i]); };
FW.i18n = { t, NAMES, get lang() { return lang; },
  set(l) { if (!L[l]) return; lang = l; try { localStorage.setItem('fw.lang', l); } catch (_) {} FW.i18n.apply(); },
  apply() { document.documentElement.lang = lang === 'pcm' ? 'en-NG' : lang; for (const el of document.querySelectorAll('[data-i18n]')) el.textContent = t(el.dataset.i18n);
    const n = document.getElementById('langNow'); if (n) n.textContent = NAMES[lang]; if (FW.ui && FW.ui.renderAccount && FW.S.csrf) FW.ui.renderAccount(); } };
})();
