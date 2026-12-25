// The admin: the same styled dialogs, select lists and menus as the forum.
import './ui-boot.js';

// The admin's search: the return key opens the first result, once it's the one for what is typed now.
document.addEventListener('keydown', (e) => {
    const input = e.target;
    if (e.key !== 'Enter' || e.isComposing || !input.matches?.('.fi-global-search-field input') || !input.value.trim()) return;
    e.preventDefault();
    const words = input.value.trim();
    const found = input.closest('.fi-global-search').querySelector('.fi-global-search-results-ctn');
    const go = (left) => {
        if (input.value.trim() !== words) return;
        if (found.dataset.query === words) found.querySelector('.fi-global-search-result-link')?.click();
        else if (left > 0) setTimeout(() => go(left - 1), 100);
    };
    go(60);
});
