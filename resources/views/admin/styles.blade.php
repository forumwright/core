{{-- Core admin pages' own styles, on Filament's runtime colour variables (Filament 5 ships no utility classes). --}}
<style>
@include('forumwright::admin.hero-styles')
.fwui-dialog,.fwui-list{--fwa-line:var(--gray-200);--fwa-muted:var(--gray-500);--fwa-text:var(--gray-950);--fwa-card:#fff;--fwa-bg:var(--gray-100);--fwa-accent:var(--primary-600);--fw-on-accent:#fff}
.dark .fwui-dialog,.dark .fwui-list{--fwa-line:color-mix(in oklab,#fff 12%,transparent);--fwa-muted:var(--gray-400);--fwa-text:#fff;--fwa-card:var(--gray-900);--fwa-bg:color-mix(in oklab,#fff 7%,transparent);--fwa-accent:var(--primary-400);--fw-on-accent:var(--gray-950)}
.fwa-field select{appearance:none;padding-inline-end:34px;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%238a94a6' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-size:16px;background-position:right 10px center}
[dir=rtl] .fwa-field select{background-position:left 10px center}
.fwa{--fwa-line:var(--gray-200);--fwa-muted:var(--gray-500);--fwa-text:var(--gray-950);--fwa-card:#fff;--fwa-soft:var(--gray-50);color:var(--fwa-text)}
.dark .fwa{--fwa-line:color-mix(in oklab,#fff 12%,transparent);--fwa-muted:var(--gray-400);--fwa-text:#fff;--fwa-card:var(--gray-900);--fwa-soft:color-mix(in oklab,#fff 4%,transparent)}
/* Boxes to tick beside pictures: level with their middle */
.fwa-rx img{translate:0 -7.9%}/* as .fw-rx-faces in app.css */.fwa-level .fi-fo-checkbox-list-option{align-items:center}.fwa-level .fi-fo-checkbox-list-option .fi-checkbox-input{margin-top:0}
.fwa-cols{display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start;margin-top:20px}
.fwa-side{flex:1 1 300px;max-width:360px;min-width:0}
.fwa-main{flex:999 1 520px;min-width:0;display:flex;flex-direction:column;gap:16px}
.fwa-card{background:var(--fwa-card);border:1px solid var(--fwa-line);border-radius:14px;min-width:0}
.fwa-pad{padding:16px 18px}
.fwa-h{margin:0;font-size:15px;font-weight:700}
.fwa-muted{color:var(--fwa-muted);font-size:13px}
.fwa-role{display:flex;align-items:center;justify-content:space-between;gap:8px;width:100%;min-height:52px;padding:6px 10px;border:0;border-radius:12px;background:transparent;color:inherit;cursor:pointer;text-align:start}
.fwa-role:hover{background:var(--fwa-soft)}
.fwa-role[aria-current=true]{background:color-mix(in oklab,var(--primary-500) 14%,transparent)}
.fwa-dot{width:12px;height:12px;border-radius:50%;flex:none}
.fwa-name{display:block;font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.fwa-move{display:flex;gap:2px}
.fwa-icon{width:28px;height:28px;border:0;border-radius:8px;background:transparent;color:var(--fwa-muted);cursor:pointer;display:grid;place-items:center}
.fwa-icon:hover:not([disabled]){background:var(--fwa-soft);color:var(--fwa-text)}
.fwa-icon[disabled]{opacity:.3;cursor:default}
.fwa-plain{background:#0f1a2e;color:#e6ecfb;border-radius:14px;padding:14px 18px}
.fwa-plain .fwa-k{margin:0;font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#9fb7ec}
.fwa-plain p{margin:6px 0 0;font-size:15px;line-height:1.55}
.fwa-sec{margin:0;padding:12px 18px;font-size:14px;font-weight:700;background:var(--fwa-soft);border-bottom:1px solid var(--fwa-line);border-radius:14px 14px 0 0}
.fwa-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:12px 18px;border-top:1px solid var(--fwa-line)}
.fwa-row:first-of-type{border-top:0}
.fwa-row-text{flex:1 1 260px;min-width:0}
.fwa-row-text p{margin:0}
.fwa-row-text .fwa-label{font-weight:600}
.fwa-seg{display:inline-flex;gap:2px;padding:3px;border-radius:999px;background:var(--fwa-soft);border:1px solid var(--fwa-line)}
.fwa-seg button{min-height:34px;padding:0 13px;border:0;border-radius:999px;background:transparent;color:var(--fwa-muted);font-weight:700;font-size:13px;cursor:pointer;white-space:nowrap}
.fwa-seg button[aria-pressed=true].is-allow{background:#16a34a;color:#fff}
.fwa-seg button[aria-pressed=true].is-unset{background:var(--fwa-card);color:var(--fwa-text);box-shadow:0 1px 3px rgba(15,26,46,.18)}
.fwa-seg button[aria-pressed=true].is-never{background:#b42318;color:#fff}
.fwa-seg button[disabled]{cursor:default}.fwa-seg button[disabled]:not([aria-pressed=true]){opacity:.4}
.fwa-chip{display:inline-flex;align-items:center;gap:6px;white-space:nowrap;border-radius:999px;padding:4px 11px;font-size:12px;font-weight:700;background:var(--fwa-soft);border:1px solid var(--fwa-line)}
.fwa-head{display:flex;flex-wrap:wrap;gap:16px;align-items:center}
.fwa-swatch{width:48px;height:48px;border-radius:14px;flex:none}
.fwa-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px}
.fwa-field label{display:block;font-weight:600;font-size:13px;margin-bottom:4px}
.fwa-field input,.fwa-field select,.fwa-field textarea{width:100%;min-height:40px;border:1px solid var(--fwa-line);border-radius:10px;padding-block:6px;padding-inline-start:10px;background-color:var(--fwa-card);color:var(--fwa-text);font:inherit}.fwa-field input,.fwa-field textarea{padding-inline-end:10px}
.fwa-field input[type=color]{padding:3px;height:40px}
/* An iPhone makes these wider than their card (as in app.css) */
@supports (-webkit-touch-callout:none){.fwa-field input:is([type=date],[type=time],[type=month],[type=week],[type=datetime-local]){appearance:none;display:flex;align-items:center}.fwa-field input::-webkit-date-and-time-value{margin:0;text-align:start}}
.fwa-error{color:var(--danger-600);font-weight:600;font-size:13px;margin-top:4px}
.dark .fwa-error{color:var(--danger-400)}
.fwa-list{list-style:none;margin:0;padding:0}
.fwa-step{display:flex;flex-wrap:wrap;gap:12px;align-items:center;padding:12px 18px;border-top:1px solid var(--fwa-line)}
.fwa-step.is-decider{background:color-mix(in oklab,var(--danger-500) 8%,transparent)}
.fwa-step.is-decider.is-yes{background:color-mix(in oklab,var(--success-500) 10%,transparent)}
.fwa-verdict{display:flex;flex-wrap:wrap;gap:16px;align-items:center;padding:20px}
.fwa-verdict h2{margin:0;font-size:22px;font-weight:800}
.fwa-mark{width:56px;height:56px;border-radius:50%;display:grid;place-items:center;flex:none;color:#fff}
.fwa-yes .fwa-mark{background:#16a34a;box-shadow:0 0 0 6px color-mix(in oklab,#16a34a 20%,transparent)}
.fwa-no .fwa-mark{background:#b42318;box-shadow:0 0 0 6px color-mix(in oklab,#b42318 20%,transparent)}
.fwa-out{border-radius:999px;padding:4px 11px;font-weight:700;font-size:12px;white-space:nowrap;background:var(--fwa-soft);color:var(--fwa-muted)}
.fwa-out.is-allow{background:#dcfce7;color:#14532d}.fwa-out.is-never,.fwa-out.is-block{background:#fde2e1;color:#7a1616}
.fwa-out.is-decides{background:#0f1a2e;color:#fff}
.fwa-ext{display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start;padding:14px 18px;border-top:1px solid var(--fwa-line)}
.fwa-ext:first-child{border-top:0}
.fwa-bad{color:var(--danger-600);font-weight:600;font-size:13px;margin:4px 0 0}
.dark .fwa-bad{color:var(--danger-400)}
.fwa-warn{color:var(--warning-700);font-weight:600;font-size:13px;margin:4px 0 0}
.dark .fwa-warn{color:var(--warning-400)}
.fwa-pill{display:inline-flex;align-items:center;white-space:nowrap;border-radius:999px;padding:4px 12px;font-size:13px;font-weight:700}
.fwa-stat{background:var(--fwa-soft);border:1px solid var(--fwa-line);border-radius:12px;padding:10px 12px;display:flex;flex-direction:column;gap:2px;min-width:0}
.fwa-stat strong{font-size:22px;font-weight:800}
.fwa-tl{display:flex;gap:12px;padding:10px 0;border-top:1px solid var(--fwa-line)}
.fwa-tl:first-child{border-top:0}
.fwa-remark{background:var(--fwa-soft);border-radius:12px;padding:10px 12px;margin-top:10px}
.fwa-said{margin:0;overflow-wrap:anywhere}[dir=rtl] .fwa-said{text-align:right}.fwa-said a,.fwa-said b{font-weight:700;color:var(--fwa-text)}.fwa-said a{transition:color .15s}.fwa-said a:hover{color:var(--primary-600)}.dark .fwa-said a:hover{color:var(--primary-400)}

/* Dashboard (fwd-): the Pro banner, news, the site overview. */
.fwd-pro{position:relative;overflow:hidden;display:grid;grid-template-columns:minmax(0,1fr) auto;gap:28px;align-items:center;padding:28px 30px;border-radius:20px;color:#fff;background:linear-gradient(135deg,#0d1b3d 0%,#1b3a80 55%,#2b59c3 100%);box-shadow:0 18px 40px -18px rgb(13 27 61/.7)}
.fwd-pro-glow{position:absolute;inset-inline-end:-80px;inset-block-start:-120px;inline-size:380px;block-size:380px;border-radius:50%;background:radial-gradient(closest-side,rgb(255 200 87/.35),transparent);pointer-events:none}
.fwd-pro-main,.fwd-pro-side{position:relative;min-width:0}
.fwd-pro-kicker{display:inline-flex;align-items:center;gap:8px;font-size:12px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#ffd27a}
.fwd-pro-dot{inline-size:8px;block-size:8px;border-radius:50%;background:#ffc857;box-shadow:0 0 0 4px rgb(255 200 87/.25)}
.fwd-pro-title{margin-block-start:8px;font-size:26px;line-height:1.15;font-weight:800;letter-spacing:-.01em;color:#fff}
.fwd-pro-lead{margin-block-start:8px;max-inline-size:62ch;color:rgb(255 255 255/.82);line-height:1.55}
.fwd-pro-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(200px,100%),1fr));gap:10px;margin-block-start:18px}
.fwd-pro-list li{padding:11px 13px;border-radius:12px;background:rgb(255 255 255/.08);border:1px solid rgb(255 255 255/.14)}
.fwd-pro-list strong{display:block;font-size:14px;color:#fff}
.fwd-pro-list span{display:block;margin-block-start:2px;font-size:12.5px;color:rgb(255 255 255/.72);line-height:1.4}
.fwd-pro-side{display:grid;justify-items:stretch;gap:10px;min-inline-size:210px;text-align:center}
.fwd-pro-price{max-inline-size:210px;margin-inline:auto;font-size:19px;font-weight:800;line-height:1.3;color:#fff;text-wrap:balance}
.fwd-pro-cta{display:block;padding:12px 18px;border-radius:999px;background:#ffc857;color:#1a1300;font-weight:800;text-decoration:none;box-shadow:0 8px 20px -8px rgb(255 200 87/.8)}.fwd-pro-cta:hover{background:#ffd47a}
.fwd-pro-key{color:#fff;font-weight:700;font-size:14px;text-decoration:underline;text-underline-offset:3px}
.fwd-pro-later{justify-self:center;padding:4px 10px;border-radius:999px;background:none;border:0;color:rgb(255 255 255/.7);font-size:13px;font-weight:600;cursor:pointer}.fwd-pro-later:hover{color:#fff;background:rgb(255 255 255/.1)}
.fwd-pro a:focus-visible,.fwd-pro button:focus-visible{outline:3px solid #ffc857;outline-offset:2px}
@media (max-width:820px){.fwd-pro{grid-template-columns:minmax(0,1fr);padding:22px 20px}.fwd-pro-title{font-size:22px}.fwd-pro-side{min-inline-size:0}}
.fwd-muted{color:var(--gray-500)}.dark .fwd-muted{color:var(--gray-400)}
.fwd-link{font-size:14px;font-weight:600;color:var(--primary-600)}.dark .fwd-link{color:var(--primary-400)}
.fwd-empty{padding:6px 0}.fwd-empty-title{font-weight:700}.fwd-empty .fwd-muted{margin-block-start:4px;font-size:14px}
.fwd-news{display:grid;gap:14px}.fwd-news li{padding-block-end:14px;border-block-end:1px solid var(--gray-200)}.dark .fwd-news li{border-color:rgb(255 255 255/.1)}.fwd-news li:last-child{border:0;padding:0}
/* Filament underlines its own text links under the pointer; here they get stronger instead (the underline for keyboard users stays). */
.fi-link:hover:not(:focus-visible),:is(.fi-ta-text-item,.fi-in-text-item) a:hover:not(:focus-visible),.fi-ta-col-has-column-url .fi-ta-text-item:hover{text-decoration:none;filter:brightness(.75)}.dark :is(.fi-link,.fi-ta-text-item a,.fi-in-text-item a,.fi-ta-col-has-column-url .fi-ta-text-item):hover{filter:brightness(1.25)}
.fwd-news-title{font-weight:700;color:inherit;text-decoration:none;transition:color .15s}.fwd-news-title:hover{color:var(--primary-700)}.dark .fwd-news-title:hover{color:var(--primary-400)}
.fwd-news-date{display:block;font-size:12.5px;margin-block-start:2px}.fwd-news-sum{margin-block-start:4px;font-size:14px;line-height:1.5}
.fwd-rows{display:grid}.fwd-row{display:grid;grid-template-columns:8.5rem minmax(0,1fr);gap:12px;padding:9px 0;border-block-end:1px solid var(--gray-100)}.dark .fwd-row{border-color:rgb(255 255 255/.07)}
.fwd-row dt{font-size:14px;color:var(--gray-500)}.dark .fwd-row dt{color:var(--gray-400)}
.fwd-row dd{display:flex;flex-wrap:wrap;align-items:center;gap:4px 8px;font-size:14px;font-weight:600;min-width:0;overflow-wrap:anywhere}
.fwd-val{display:inline-flex;align-items:baseline;gap:8px;min-width:0}.fwd-val .fwd-state{transform:translateY(-1px)}
@media (max-width:480px){.fwd-row{grid-template-columns:6.5rem minmax(0,1fr)}}
.fwd-hint{flex-basis:100%;font-weight:400;font-size:13px;color:var(--gray-500)}.dark .fwd-hint{color:var(--gray-400)}
.fwd-code{flex-basis:100%;max-width:100%;margin-top:4px;padding:8px 10px;border-radius:8px;background:var(--gray-100);color:var(--gray-800);font:500 12px/1.5 ui-monospace,Menlo,monospace;text-align:start;overflow-wrap:anywhere;user-select:all}.dark .fwd-code{background:rgb(255 255 255/.06);color:var(--gray-200)}
.fwd-state{flex:none;inline-size:9px;block-size:9px;border-radius:50%}.fwd-state-ok{background:#16a34a}.fwd-state-warn{background:#f59e0b}.fwd-state-bad{background:#dc2626}
.fwd-maint{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-block-start:16px;padding:14px;border-radius:14px;background:var(--gray-50)}.dark .fwd-maint{background:rgb(255 255 255/.04)}
.fwd-maint>div{flex:1 1 16rem;min-width:0}.fwd-maint-title{font-weight:700}.fwd-maint .fwd-muted{font-size:13.5px;margin-block-start:2px}
.fwd-ran{display:grid;gap:6px;margin-block-start:12px;font-size:14px}.fwd-ran li{display:flex;align-items:center;gap:8px}

.fwd-small{font-size:13px}.fwd-big{font-size:30px;font-weight:800;line-height:1.1}.fwd-big .fwd-muted{font-size:14px;font-weight:500}
.fwd-live{display:inline-flex;align-items:center;gap:8px}.fwd-live-dot{inline-size:9px;block-size:9px;border-radius:50%;background:#16a34a;box-shadow:0 0 0 0 rgb(22 163 74/.6);animation:fwd-pulse 2s infinite}
@keyframes fwd-pulse{70%{box-shadow:0 0 0 8px rgb(22 163 74/0)}100%{box-shadow:0 0 0 0 rgb(22 163 74/0)}}@media (prefers-reduced-motion:reduce){.fwd-live-dot{animation:none}}
.fwd-face{display:inline-flex;flex:none;align-items:center;justify-content:center;border-radius:50%;object-fit:cover;background:var(--primary-100);color:var(--primary-700);font-size:12px;font-weight:800}.dark .fwd-face-i{background:color-mix(in oklab,var(--primary-400) 22%,transparent);color:var(--primary-200)}
.fwd-people{display:flex;flex-wrap:wrap;gap:8px;margin-block-start:14px}.fwd-people li{position:relative}.fwd-people a{display:block;border-radius:50%}
.fwd-on{position:absolute;inset-inline-end:-1px;inset-block-end:-1px;inline-size:11px;block-size:11px;border-radius:50%;background:#16a34a;border:2px solid #fff}.dark .fwd-on{border-color:var(--gray-900)}
.fwd-more{display:inline-flex;align-items:center;justify-content:center;inline-size:36px;block-size:36px;border-radius:50%;background:var(--gray-100);font-size:12px;font-weight:800}.dark .fwd-more{background:rgb(255 255 255/.08)}
.fwd-list,.fwd-hot{display:grid;gap:12px}.fwd-list li,.fwd-hot li{display:flex;align-items:center;gap:12px;min-width:0}
.fwd-list-main{display:grid;min-width:0}.fwd-list-title{font-weight:700;color:inherit;text-decoration:none;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;transition:color .15s}.fwd-list-title:hover{color:var(--primary-700)}.dark .fwd-list-title:hover{color:var(--primary-400)}
.fwd-list-main .fwd-small{overflow-wrap:anywhere}
.fwd-hot-n{flex:none;display:inline-flex;align-items:center;justify-content:center;inline-size:30px;block-size:30px;border-radius:10px;background:linear-gradient(135deg,#ff8a3d,#e0452b);color:#fff;font-weight:800;font-size:14px}
.fwd-hot li:nth-child(n+4) .fwd-hot-n{background:var(--gray-100);color:var(--gray-600)}.dark .fwd-hot li:nth-child(n+4) .fwd-hot-n{background:rgb(255 255 255/.08);color:var(--gray-300)}
.sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}

/* Layout for Forumwright's own admin pages (Filament 5 ships no utility classes). */
.fwa-cols:where(:not(:has(>.fwa-side))){display:grid;gap:24px;align-items:start}@media (min-width:1280px){.fwa-cols:where(:not(:has(>.fwa-side))){grid-template-columns:minmax(0,1fr) 24rem}}
.fwa-stack{display:grid;grid-template-columns:minmax(0,1fr);gap:24px;align-content:start;min-width:0}
.fwa-actions{display:flex;flex-wrap:wrap;gap:12px}
.fwa-note{margin:0;padding:0;font-size:14px;color:var(--gray-500);line-height:1.55}.dark .fwa-note{color:var(--gray-400)}
.fwa-note+.fwa-note{margin-top:10px}
.fwa-steps{margin:0;padding-inline-start:1.4em;list-style:decimal;display:grid;gap:10px;font-size:14.5px;line-height:1.55}.fwa-steps a{color:var(--primary-600);text-decoration:underline;text-underline-offset:3px}.dark .fwa-steps a{color:var(--primary-400)}
.fwa-strong{margin-top:8px;font-size:14px;font-weight:600}
.fwa-code{margin-top:8px;padding:8px 10px;border-radius:8px;background:var(--gray-100);font:12px/1.5 ui-monospace,SFMono-Regular,Menlo,monospace;overflow-wrap:anywhere}.dark .fwa-code{background:rgb(255 255 255/.06)}
.fwa-events{display:grid;gap:4px;margin-top:6px;font:12px/1.5 ui-monospace,SFMono-Regular,Menlo,monospace}
.fwa-feat{display:grid;gap:12px}.fwa-feat.is-wide{gap:18px 28px;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr))}.fwa-feat li{display:flex;gap:12px;align-items:flex-start}
.fwa-tick{flex:none;display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;margin-top:2px;border-radius:50%;font-size:12px;font-weight:700;background:var(--gray-200);color:var(--gray-600)}.fwa-tick.is-on{background:#16a34a;color:#fff}.dark .fwa-tick:not(.is-on){background:rgb(255 255 255/.1);color:var(--gray-300)}
.fwa-feat b{display:block;font-size:14px}.fwa-feat small{display:block;font-size:12px;color:var(--gray-500)}.dark .fwa-feat small{color:var(--gray-400)}
.fwa-servers{display:grid;gap:4px;margin-top:12px;font-size:14px}.fwa-servers li{display:flex;justify-content:space-between;gap:8px}

.fwa-cols-wide{}@media (min-width:1280px){.fwa-cols-wide{grid-template-columns:minmax(0,30rem) minmax(0,1fr)}}
.fwa-sticky{align-self:start}@media (min-width:1280px){.fwa-sticky{position:sticky;top:80px}}
.fwa-preview-bar{display:flex;justify-content:space-between;gap:8px;margin-bottom:8px;font-size:13px;color:var(--gray-500)}.dark .fwa-preview-bar{color:var(--gray-400)}
.fwa-preview{display:block;width:100%;height:min(70vh,46rem);border:1px solid var(--gray-200);border-radius:14px;background:#fff;box-shadow:0 1px 3px rgb(0 0 0/.06)}.dark .fwa-preview{border-color:rgb(255 255 255/.1)}
.fwa-checks{display:grid;gap:6px;font-size:14px}.fwa-checks li{display:flex;align-items:center;gap:8px}.fwa-checks b{margin-inline-start:auto}
.fwa-check{display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:50%;font-size:12px;font-weight:800;color:#fff;background:#b45309}.fwa-check.is-ok{background:#16a34a}.fwa-check.is-low{background:#dc2626}
.fwa-update-hero{position:relative;overflow:hidden;border-radius:16px;padding:24px;color:#fff;background:radial-gradient(120% 140% at 100% 0%,#2b59c3 0%,#16264d 55%,#0d1b3d 100%);box-shadow:0 18px 40px -22px rgb(13 27 61/.7)}
.fwa-update-hero.is-security{background:radial-gradient(120% 140% at 100% 0%,#c2410c 0%,#5b1a0a 55%,#2a0d06 100%)}
.fwa-update-hero h2{margin:4px 0 6px;font-size:26px;line-height:1.2;font-weight:800;color:#fff}
.fwa-update-hero p{margin:0;color:rgb(255 255 255/.85);font-size:14px}.fwa-update-hero b{color:#fff}
.fwa-update-hero .fwa-actions{margin-top:16px}
.fwa-update-hero .fwa-taglinks a{color:#fff;background:rgb(255 255 255/.16)}.fwa-update-hero .fwa-taglinks a:focus-visible{outline-color:#ffc857}
.fwa-update-kicker{display:inline-block;padding:3px 10px;border-radius:999px;background:rgb(255 255 255/.14);font-size:12px;font-weight:800;letter-spacing:.04em;text-transform:uppercase;color:#fff}
.fwa-taglinks{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0 0;padding:0;list-style:none}
.fwa-taglinks :is(a,b){display:inline-flex;align-items:center;gap:8px;min-block-size:44px;padding:0 14px;border-radius:12px;font-size:14px;font-weight:600;overflow-wrap:anywhere;color:var(--gray-900);background:var(--gray-100);text-decoration:none}
.dark .fwa-taglinks :is(a,b){color:#fff;background:rgb(255 255 255/.1)}
.fwa-taglinks a{transition:background-color .15s}.fwa-taglinks a:hover{background:var(--gray-200)}.dark .fwa-taglinks a:hover{background:rgb(255 255 255/.18)}.fwa-update-hero .fwa-taglinks a:hover{background:rgb(255 255 255/.26)}.fwa-taglinks a:focus-visible{outline:3px solid var(--primary-500);outline-offset:2px}
:is(.fwa-taglinks,.fwa-closed) a span{flex:none;inline-size:10px;block-size:10px;border-radius:50%;box-shadow:0 0 0 1px rgb(128 128 128/.7)}
.fwa-closed{margin:12px 0 0;padding:0;list-style:none}.fwa-closed li{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:4px 12px;padding:6px 0;border-top:1px solid var(--gray-200)}.dark .fwa-closed li{border-color:rgb(255 255 255/.1)}
.fwa-closed a{flex:1 1 8rem;display:inline-flex;align-items:center;gap:8px;min-block-size:44px;min-inline-size:0;font-size:14px;font-weight:600;overflow-wrap:anywhere;color:var(--gray-900);text-decoration:none}.dark .fwa-closed a{color:#fff}
.fwa-closed a{transition:color .15s}.fwa-closed a:hover{color:var(--primary-700)}.dark .fwa-closed a:hover{color:var(--primary-400)}.fwa-closed a:focus-visible{outline:3px solid var(--primary-500);outline-offset:2px;border-radius:6px}.fwa-closed small{font-size:13px;overflow-wrap:anywhere;color:var(--gray-600)}.dark .fwa-closed small{color:var(--gray-300)}.fwa-closed button{min-block-size:44px}
.fwa-areas{margin-top:14px;padding-top:14px;border-top:1px solid var(--gray-200)}.dark .fwa-areas{border-color:rgb(255 255 255/.1)}
.fwa-areas h3{margin:0 0 4px;font-size:15px;font-weight:700;color:var(--gray-950)}.dark .fwa-areas h3{color:#fff}
.fwa-checks li:has(.fwa-check + span){align-items:flex-start}.fwa-checks li .fwa-check{flex:none;margin-top:1px}
.fwa-prose{font-size:14px;line-height:1.6;color:var(--gray-700)}.dark .fwa-prose{color:var(--gray-300)}.fwa-prose ul{list-style:disc;padding-inline-start:20px}.fwa-prose p+p,.fwa-prose ul{margin-top:8px}.fwa-prose a{color:var(--primary-600);text-decoration:underline}
.fwa-input{flex:1 1 12rem;min-width:0;min-height:36px;border:1px solid var(--gray-300);border-radius:8px;padding:6px 10px;background:transparent;color:inherit;font:inherit;font-size:14px}.dark .fwa-input{border-color:rgb(255 255 255/.15)}
.fwa-themes{display:grid;gap:10px;margin-top:14px}.fwa-themes li{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
.fwa-swatches{display:inline-flex;border-radius:8px;overflow:hidden;box-shadow:0 0 0 1px rgb(0 0 0/.1)}.fwa-swatches span{width:14px;height:28px}
.fwa-theme-name{flex:1 1 8rem;min-width:0}.fwa-theme-name b{display:block;font-size:14px}.fwa-theme-name small{font-size:12px;color:var(--gray-500)}
.fwa-progress{height:10px;border-radius:999px;background:var(--gray-200);overflow:hidden}.dark .fwa-progress{background:rgb(255 255 255/.1)}.fwa-progress span{display:block;height:100%;background:var(--primary-600);border-radius:inherit;transition:width .4s}
.fwa-tabs{display:flex;flex-wrap:wrap;gap:4px;padding:4px;margin:0 0 4px;border-radius:14px;background:var(--gray-100);width:fit-content;max-width:100%}
.dark .fwa-tabs{background:color-mix(in oklab,#fff 6%,transparent)}
.fwa-tab{display:inline-flex;align-items:center;gap:8px;min-height:40px;padding:0 18px;border-radius:10px;font-size:14px;font-weight:600;color:var(--gray-600);text-decoration:none}
.dark .fwa-tab{color:var(--gray-300)}
.fwa-tab:hover{color:var(--gray-950);background:color-mix(in oklab,var(--gray-950) 5%,transparent)}
.dark .fwa-tab:hover{color:#fff;background:color-mix(in oklab,#fff 8%,transparent)}
.fwa-tab.is-on{background:#fff;color:var(--gray-950);box-shadow:0 1px 3px rgb(0 0 0/.12)}
.dark .fwa-tab.is-on{background:var(--gray-800);color:#fff}
.dark .fi-fo-file-upload .filepond--label-action:not(:hover){color:var(--primary-300)}
.fwa-tab-badge{padding:1px 7px;border-radius:999px;background:var(--primary-600);color:#fff;font-size:10px;font-weight:800;letter-spacing:.04em}
.dark .fwa-tab-badge{background:var(--primary-400);color:var(--gray-950)}
.fwa-num{width:5.5rem;min-height:40px;padding:0 10px;border-radius:10px;border:1px solid var(--gray-300);background:#fff;color:var(--gray-950);box-shadow:0 1px 2px rgb(0 0 0/.05)}
.dark .fwa-num{border-color:color-mix(in oklab,#fff 18%,transparent);background:color-mix(in oklab,#fff 5%,transparent);color:#fff;box-shadow:none}
.fwa-num:focus{outline:2px solid var(--primary-600);outline-offset:1px}
.dark .fwa-num:focus{outline-color:var(--primary-400)}
.fwa-bsky{display:grid;gap:18px}
.fwa-bsky h2,.fwa-bsky h3{margin:0;font-weight:700}
.fwa-bsky h3{font-size:16px}
.fwa-bsky h3 .fwa-muted{font-weight:400;margin-inline-start:6px}
.fwa-mail .fwa-bsky-bars i i{background:linear-gradient(90deg,#0a7a5e,#17b890)}[dir=rtl] .fwa-mail .fwa-bsky-bars i i{background:linear-gradient(270deg,#0a7a5e,#17b890)}
.fwa-mail-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:12px;margin-top:14px}
.fwa-mail-tiles button{display:flex;gap:12px;align-items:center;text-align:start;min-height:74px;padding:12px 14px;border-radius:16px;border:2px solid var(--fwa-line);background:var(--fwa-card);color:var(--fwa-text);font:inherit;cursor:pointer;min-width:0}
.fwa-mail-tiles button:hover{border-color:var(--gray-400)}.fwa-mail-tiles button[aria-pressed=true]{border-color:var(--primary-600);box-shadow:0 0 0 3px color-mix(in oklab,var(--primary-600) 16%,transparent)}.dark .fwa-mail-tiles button[aria-pressed=true]{border-color:var(--primary-400)}
.fwa-mail-tiles b{display:block;font-size:15px;font-weight:700}.fwa-mail-tiles small{display:block;font-size:13px;line-height:1.35;color:var(--fwa-muted)}.fwa-mail-tiles span+span{min-width:0}
.fwa-mail-badge{flex:none;width:42px;height:42px;border-radius:13px;display:grid;place-items:center;font-weight:700;font-size:19px}
.fwa-mail-fields{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:14px;margin-top:16px}.fwa-mail-fields>*{grid-column:span 2}.fwa-mail-fields .is-wide{grid-column:span 4}.fwa-mail-fields .is-half{grid-column:span 3}.fwa-mail-fields .is-all{grid-column:1/-1}
.fwa-mail .fwa-field input,.fwa-mail .fwa-field select{min-height:46px;padding:9px 13px;border-radius:11px;font-size:16px}[dir=rtl] .fwa-mail input[dir=ltr]{text-align:right}
.fwa-mail-fields+.fwa-bsky-say{margin-top:12px}.fwa-mail .fwa-error{margin:12px 0 0;overflow-wrap:anywhere}
.fwa-mail-row{display:flex;flex-wrap:wrap;gap:10px;margin-top:18px}
.fwa-mail-btn{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 20px;border-radius:12px;border:1.5px solid transparent;background:var(--primary-600);color:#fff;font:inherit;font-size:15px;font-weight:700;cursor:pointer}.dark .fwa-mail-btn:not(.is-line){background:var(--primary-400);color:var(--gray-950)}.fwa-mail-btn:hover{filter:brightness(1.08)}.fwa-mail-btn:disabled{opacity:.6;cursor:default}
.fwa-mail-btn.is-line{background:transparent;border-color:var(--fwa-line);color:var(--fwa-text)}.fwa-mail-btn.is-line:hover{background:var(--fwa-soft);filter:none}.fwa-mail-btn.is-small{padding:0 14px;font-size:14px;flex:none}.fwa-mail-btn.is-wide{width:100%;margin-top:12px}.fwa-bsky-pad>.fwa-mail-btn:not(.is-wide){margin-top:14px}
.fwa-mail-steps{list-style:none;margin:8px 0 0;padding:0}.fwa-mail-steps li{display:flex;gap:12px;align-items:flex-start;padding:11px 0}.fwa-mail-steps li>span{flex:none;width:26px;height:26px;border-radius:50%;display:grid;place-items:center}.fwa-mail-steps li>div{min-width:0}.fwa-mail-steps b{font-size:15px;overflow-wrap:anywhere}.fwa-mail-steps p{margin:2px 0 0;font-size:14px;line-height:1.5;color:var(--fwa-muted);overflow-wrap:anywhere}
.fwa-mail-steps .is-ok>span,.fwa-mail-why.is-ok{background:#dcf5ec;color:#0b6b4f}.fwa-mail-steps .is-bad>span,.fwa-mail-why.is-bad{background:#fde8e6;color:#a3231a}.dark .fwa-mail-steps .is-ok>span,.dark .fwa-mail-why.is-ok{background:#0f3a2d;color:#7ce7c0}.dark .fwa-mail-steps .is-bad>span,.dark .fwa-mail-why.is-bad{background:#451a17;color:#ffb4ad}
.fwa-mail-why{flex:none;padding:4px 11px;border-radius:999px;background:#fff4d6;color:#7a5200;font-size:12.5px;font-weight:700;white-space:nowrap}.dark .fwa-mail-why{background:#3a2c0a;color:#ffd98a}
.fwa-mail-days{display:flex;align-items:flex-end;gap:5px;height:82px;margin-top:16px;border-bottom:1px solid var(--fwa-line)}.fwa-mail-days span{flex:1;min-width:0;height:100%;display:flex;align-items:flex-end}.fwa-mail-days i{display:block;width:100%;border-radius:4px 4px 0 0;background:linear-gradient(#17b890,#0a7a5e)}
.fwa-mail-axis{display:flex;justify-content:space-between;margin:6px 0 0;font-size:12.5px;color:var(--fwa-muted)}
.fwa-mail-people,.fwa-mail-dns{list-style:none;margin:12px 0 0;padding:0}.fwa-mail-people li{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;padding:12px 0;border-top:1px solid var(--fwa-line)}.fwa-mail-people li>div{flex:1 1 180px;min-width:0}.fwa-mail-people b{font-size:15px;color:var(--fwa-text);overflow-wrap:anywhere}.fwa-mail-people .fwa-muted{display:block;font-size:13.5px;overflow-wrap:anywhere}
.fwa-mail-face>*{display:grid;place-items:center;width:40px;height:40px;border-radius:50%;overflow:hidden;background:#dcf5ec;color:#0b6b4f;font-size:14px;font-weight:700}.fwa-mail-face img{width:100%;height:100%;object-fit:cover}.dark .fwa-mail-face>*{background:#0f3a2d;color:#7ce7c0}
.fwa-mail-dns li{padding:13px 0;border-top:1px solid var(--fwa-line)}.fwa-mail-dns-top{display:flex;gap:12px;align-items:flex-start}.fwa-mail-dns-top>div{flex:1;min-width:0}.fwa-mail-dns-top b{font-size:15px}.fwa-mail-dns-top p{margin:2px 0 0;font-size:14px;line-height:1.45;color:var(--fwa-muted);overflow-wrap:anywhere}
.fwa-mail-record{margin-top:12px;padding:14px;border-radius:14px;background:var(--fwa-soft);border:1px solid var(--fwa-line);font-size:13.5px;line-height:1.5;overflow-wrap:anywhere}.fwa-mail-record>div{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:10px}.fwa-mail-record code,.fwa-mail-record input{flex:1 1 200px;min-width:0;width:auto!important}.fwa-mail-record code{padding:10px 12px;border-radius:10px;background:var(--fwa-card);border:1px solid var(--fwa-line);font-size:13px;overflow-wrap:anywhere}
.fwa-mail-through{display:flex;align-items:center;gap:12px;margin:14px 0}.fwa-mail-through>div{min-width:0}.fwa-mail-through b{display:block;font-size:16px}.fwa-mail-through .fwa-muted{font-size:13.5px;overflow-wrap:anywhere}
.fwa-in-row{display:flex;gap:14px;align-items:flex-start;margin-top:14px}.fwa-in-row+.fwa-in-row,.fwa-in-part{padding-top:14px;border-top:1px solid var(--fwa-line);margin-top:14px}.fwa-in-row>div{flex:1;min-width:0}.fwa-in-row p{margin:4px 0 0;font-size:14px;line-height:1.5;color:var(--fwa-muted)}
.fwa-in-name{display:flex;flex-wrap:wrap;align-items:center;gap:4px 9px}.fwa-in-name b{font-size:15px}.fwa-in-row p.fwa-in-n{margin-top:6px}.fwa-in-n b{font-size:22px;color:var(--fwa-text);font-variant-numeric:tabular-nums}
.fwa-in-pro{flex:none;padding:3px 10px;border-radius:999px;background:linear-gradient(140deg,#ffe9ae,#ffb92e);color:#4a2c00;font-size:12px;font-weight:700}
.fwa-in-addr{display:flex;align-items:center;gap:10px;margin-top:12px;padding:6px 6px 6px 12px;padding-inline:12px 6px;border-radius:12px;background:var(--fwa-soft);font-size:14px;font-weight:600}.fwa-in-addr span:first-child{flex:1;min-width:0;overflow-wrap:anywhere}
.fwa-mail .fwa-bsky-switch[aria-checked=true]{background:#0a7a5e}.fwa-mail .fwa-bsky-switch{margin:0}.fwa-mail .fwa-bsky-switch:disabled{opacity:.55;cursor:not-allowed}
.fwa-in-state{display:flex;gap:10px;align-items:flex-start;margin:14px 0 0;padding:12px 14px;border-radius:12px;background:var(--fwa-soft);font-size:14px;line-height:1.5;overflow-wrap:anywhere}.fwa-in-state>.fwa-mail-why{white-space:normal}.fwa-in-state.is-bad{background:#fde8e6;color:#8a1c14}.dark .fwa-in-state.is-bad{background:#3b1512;color:#ffc9c3}
.fwa-in-form{display:grid;gap:14px;margin-top:14px}.fwa-in-two{display:grid;grid-template-columns:minmax(0,1fr) 96px;gap:12px}.fwa-in-form .fwa-mail-record{margin-top:0}.fwa-in-form .fwa-error{margin:0}.fwa-in-form small{display:block;margin-top:5px;font-size:13px;line-height:1.45;color:var(--fwa-muted)}
.fwa-in-tags{list-style:none;margin:10px 0 0;padding:0;font-size:13.5px}.fwa-in-tags li{display:flex;flex-wrap:wrap;gap:2px 10px;justify-content:space-between;padding:7px 0;border-top:1px solid var(--fwa-line)}.fwa-in-tags li span{overflow-wrap:anywhere;min-width:0}.fwa-in-more[open] summary svg{transform:rotate(180deg)}.fwa-in-more summary::-webkit-details-marker{display:none}.fwa-in-more summary{list-style:none;justify-content:space-between;min-height:44px;display:flex;align-items:center;cursor:pointer;font-size:14px;font-weight:600}
.fwa-mail :is(input,select):focus-visible{outline:3px solid var(--primary-500);outline-offset:1px}
@media (min-width:561px){.fwa-mail-people li{flex-wrap:nowrap}.fwa-mail-people li>div{flex:1 1 0}.fwa-mail-axis .is-phone{display:none}}
@media (max-width:560px){.fwa-mail-axis .is-wide{display:none}.fwa-mail-fields>*,.fwa-mail-fields .is-half,.fwa-mail-fields .is-wide{grid-column:1/-1}.fwa-mail-tiles{grid-template-columns:minmax(0,1fr)}.fwa-mail-days{gap:3px}.fwa-mail-days span:nth-child(-n+12){display:none}.fwa-mail .fwa-mail-btn:not(.is-small){width:100%}.fwa-mail-people .is-small{margin-inline-start:auto}}
.fwa-bsky-why.is-back{background:#dcf5e6;color:#14623a}.dark .fwa-bsky-why.is-back{background:#123a26;color:#9ff0c2}
.fwa-bsky-face{flex:none;align-self:flex-start}.fwa-bsky-face>*{display:grid;place-items:center;width:40px;height:40px;border-radius:50%;overflow:hidden;background:#ece4ff;color:#5427b8;font-size:14px;font-weight:700}.fwa-bsky-face img{width:100%;height:100%;object-fit:cover}.dark .fwa-bsky-face>*{background:#2f2154;color:#d9c9ff}
.fwa-bsky-bars{list-style:none;margin:12px 0 0;padding:0;display:grid;gap:12px;font-size:14.5px}.fwa-bsky-bars span{display:flex;justify-content:space-between;gap:12px;overflow-wrap:anywhere}
.fwa-bsky-bars i{display:block;height:8px;border-radius:8px;background:var(--fwa-line)}.fwa-bsky-bars>li>i{margin-top:6px}.fwa-bsky-bars i i{background:linear-gradient(90deg,#7a3ff2,#a47bff)}[dir=rtl] .fwa-bsky-bars i i{background:linear-gradient(270deg,#7a3ff2,#a47bff)}
.fwa-bsky-what{margin:12px 0 0;display:grid;grid-template-columns:repeat(3,auto);gap:8px}.fwa-bsky-what div{display:flex;flex-direction:column-reverse;padding:12px 10px;border-radius:14px;background:var(--fwa-soft)}.fwa-bsky-what dt{font-size:13px;color:var(--fwa-muted);overflow-wrap:anywhere}.fwa-bsky-what dd{margin:0;font-size:24px;font-weight:700;line-height:1.2}
.fwa-bsky-list img{flex:none;width:76px;height:52px;border-radius:10px;object-fit:cover;background:var(--fwa-soft)}
.fwa-bsky-cols{display:grid;gap:18px;align-items:start}@media (min-width:1100px){.fwa-bsky-cols{grid-template-columns:minmax(0,1.75fr) minmax(0,1fr)}}
.fwa-bsky .fwa-stack{display:grid;gap:18px;min-width:0}
/* One column: the cards of both sides in their own order. */
@media (max-width:1099.98px){.fwa-bsky-cols.is-mixed>.fwa-stack{display:contents}.is-mixed .is-later{order:1}.is-mixed .is-last{order:2}}
.fwa-bsky-pad{padding:20px 22px;border-radius:20px}
.fwa-bsky-pad.is-offer{border:2px solid var(--primary-600)}.dark .fwa-bsky-pad.is-offer{border-color:var(--primary-400)}
.fwa-bsky-say{margin:6px 0 0;font-size:14px;line-height:1.55;color:var(--fwa-muted);overflow-wrap:anywhere}.fwa-bsky-say b{color:var(--fwa-text)}
.fwa-bsky-aside{margin:14px 0 0;padding:12px 14px;border-radius:12px;background:var(--fwa-soft);font-size:13.5px;line-height:1.45}
.fwa-bsky-list{list-style:none;margin:12px 0 0;padding:0}
.fwa-bsky-list li{display:flex;flex-wrap:wrap;align-items:center;gap:4px 12px;padding:11px 0;border-top:1px solid var(--fwa-line);font-size:15px}
.fwa-bsky-list li b{display:block;font-weight:600;line-height:1.35;overflow-wrap:anywhere}
.fwa-bsky-list li>a:not(.fwa-bsky-title){display:inline-flex;align-items:center;gap:6px;min-height:44px;font-size:14px;font-weight:700;color:var(--primary-600)}.dark .fwa-bsky-list li>a:not(.fwa-bsky-title){color:var(--primary-400)}
.fwa-bsky-title{flex:1 1 200px;min-width:0;font-weight:600;color:var(--fwa-text);overflow-wrap:anywhere;transition:color .15s}.fwa-bsky-title:hover{color:var(--primary-700)}.dark .fwa-bsky-title:hover{color:var(--primary-400)}
.fwa-bsky-why{padding:4px 11px;border-radius:999px;background:#fff4d6;color:#7a5200;font-size:12.5px;font-weight:700}.fwa-bsky-why.is-soon{background:#dcecff;color:#0b4a9c}
.dark .fwa-bsky-why{background:#3a2c0a;color:#ffd98a}.dark .fwa-bsky-why.is-soon{background:#12305a;color:#b9d7ff}
.fwa-bsky-n{margin:8px 0 0}.fwa-bsky-n b{font-size:32px;line-height:1.1}
.fwa-bsky .fwa-field select{min-height:44px;font-size:16px}.fwa-bsky-ask{display:flex;gap:14px;align-items:flex-start}.fwa-bsky-ask>div{flex:1;min-width:0}
.fwa-bsky-switch{flex:none;width:46px;height:28px;margin:8px 0;position:relative;border:0;border-radius:999px;background:#717b8c;cursor:pointer}
.fwa-bsky-switch::after{content:"";position:absolute;inset:-8px -4px}
.fwa-bsky-switch span{position:absolute;top:3px;inset-inline-start:3px;width:22px;height:22px;border-radius:50%;background:#fff;transition:inset-inline-start .15s}
.fwa-bsky-switch[aria-checked=true]{background:var(--primary-600)}.fwa-bsky-switch[aria-checked=true] span{inset-inline-start:21px}
.fwa-bsky :is(a,button):focus-visible{outline:3px solid var(--primary-500);outline-offset:2px}
@media (prefers-reduced-motion:reduce){.fwa-bsky-switch span{transition:none}}
/* On an extension's page: Extensions › Badges, and its other pages. */
.fwa-way{display:flex;flex-direction:column;gap:10px;margin-block:20px -14px;min-width:0}.fwa-way>nav:first-child{display:flex;flex-wrap:wrap;align-items:center;gap:0 9px;font-size:14.5px;color:var(--fwa-muted)}
.fwa-way>nav:first-child a{display:inline-flex;align-items:center;min-height:44px;color:var(--primary-600);font-weight:650;text-decoration:none}.dark .fwa-way>nav:first-child a{color:var(--primary-400)}.fwa-way>nav:first-child span{overflow-wrap:anywhere}
.fwa-way-tabs{display:flex;flex-wrap:wrap;gap:8px}.fwa-way-tabs a{display:inline-flex;align-items:center;gap:8px;flex:none;min-height:44px;padding:0 17px;border:1px solid var(--fwa-line);border-radius:999px;background:var(--fwa-card);color:var(--fwa-text);font-weight:650;font-size:14px;text-decoration:none}
.fwa-way-tabs [aria-current]{background:var(--fwa-text);color:var(--fwa-card);border-color:transparent}.dark .fwa-way-tabs [aria-current]{color:#111827}.fwa-way-n{display:grid;place-items:center;min-width:22px;height:22px;padding-inline:6px;border-radius:99px;background:#ffc857;color:#241800;font-size:12px;font-weight:800}
.fwa-way a:focus-visible{outline:3px solid var(--primary-500);outline-offset:2px;border-radius:99px}
@media (max-width:640px){.fwa-way-tabs{flex-wrap:nowrap;overflow-x:auto;margin-inline:-16px;padding:3px 16px;scrollbar-width:none}}
</style>
<script>Object.assign(document.documentElement.dataset,{fwOk:'OK',fwCancel:'Cancel',fwSure:'Are you sure?'})</script>
@vite('resources/js/admin.js')
