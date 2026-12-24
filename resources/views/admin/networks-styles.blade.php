{{-- The Networks page and each network's setup share these. On Filament's runtime colours, like the other admin pages. --}}
<style>
.fwn{--n-line:var(--gray-200);--n-mu:var(--gray-600);--n-tx:var(--gray-950);--n-card:#fff;--n-field:var(--gray-50);--n-ac:var(--primary-600);--n-so:var(--primary-50);--n-os:var(--primary-700);--n-on:#fff;--n-ok:#0b6b42;--n-okbg:#d8f3e5;--n-am:#7a4a00;--n-ambg:#ffeccb;--n-go:#0b7a4b;--n-off:#7b8597;display:flex;flex-direction:column;gap:18px;color:var(--n-tx);container-type:inline-size;min-width:0}
.dark .fwn{--n-line:color-mix(in oklab,#fff 13%,transparent);--n-mu:var(--gray-400);--n-tx:#fff;--n-card:var(--gray-900);--n-field:color-mix(in oklab,#fff 5%,transparent);--n-ac:var(--primary-400);--n-so:color-mix(in oklab,var(--primary-400) 16%,transparent);--n-os:var(--primary-300);--n-on:var(--gray-950);--n-ok:#7be3ad;--n-okbg:#123a2a;--n-am:#ffd27a;--n-ambg:#423214;--n-go:#5be3a0}
.fwn p,.fwn h2,.fwn h3,.fwn ul,.fwn ol{margin:0;padding:0}.fwn ul,.fwn ol{list-style:none}
.fwn-card{background:var(--n-card);border:1px solid var(--n-line);border-radius:20px;padding:20px 22px;min-width:0}
.fwn-h{font-size:18px;font-weight:800}.fwn-mu{color:var(--n-mu);font-size:15px;line-height:1.5}
/* The band: the site, its roads and the networks at their ends (network-fan) */
.fh-map:has(.fwn-fan){width:clamp(436px,100cqi - 384px,600px)}
.fwn-fan{--s:var(--sq);--w:var(--wide);--home:78px;--words:148px;--far:0px;--to:calc(100% - var(--words) - var(--s) - var(--far) - 12px);position:absolute;inset:0}
.fwn-fan.is-many{--words:204px;--far:42px}
.fwn-run svg{position:absolute;top:0;inset-inline-start:calc(var(--home) - 20px);width:calc(var(--to) + var(--s)/2 - var(--home) + 20px);height:100%;overflow:visible}[dir=rtl] .fwn-run svg{transform:scaleX(-1)}
.fwn-run path{vector-effect:non-scaling-stroke}
.fwn-edge{stroke:color-mix(in srgb,var(--k) 34%,var(--a));stroke-width:var(--w)}.fwn-fill{stroke:color-mix(in srgb,var(--b) 62%,#000);stroke-width:calc(var(--w) - 2.5px)}.fwn-line{stroke:color-mix(in srgb,var(--k) 42%,transparent);stroke-width:1px;stroke-dasharray:8 8}
.is-many .fwn-line{display:none}
.fwn-fan .fwn-o{stroke:#ffc857}.fwn-fan .fwn-i{stroke:#5be3a0}.fwn-lane path{stroke-width:min(5.5px,var(--w)*.34);stroke-linecap:round;stroke-dasharray:0 22}
.fwn-run.is-both .fwn-lane.is-o{top:calc(var(--w)*-.25)}.fwn-run.is-both .fwn-lane.is-i{top:calc(var(--w)*.25)}
.fwn-run:is(.is-out,.is-in) .fwn-line{display:none}.fwn-run.is-none .fwn-fill{display:none}.fwn-run.is-none .fwn-edge{stroke-width:4px;stroke-linecap:round;stroke-dasharray:0 10}
.fwn-run.is-broken .fwn-edge{stroke:#ffc857}.fwn-run.is-broken .fwn-line{display:inline;stroke:#ffc857;stroke-width:3px;stroke-dasharray:8 9}
.fwn-home{position:absolute;top:50%;inset-inline-start:7px;width:calc(var(--home) - 7px);height:124px;translate:0 -50%;display:grid;place-items:center;border-radius:22px;background:#fff;color:#1b1136;font-size:23px;font-weight:800;box-shadow:0 0 0 7px rgba(255,255,255,.18)}
.fwn-end-of{position:absolute;top:var(--y);inset-inline:var(--to) 0;translate:0 -50%;display:flex;align-items:center;gap:12px}
.fwn-end-of .fwn-logo{position:relative;width:var(--s);height:var(--s);border-radius:calc(var(--s)*.28)}.fwn-end-of .fwn-logo b{position:absolute;top:-6px;inset-inline-end:-6px;display:grid;place-items:center;width:17px;height:17px;border-radius:50%;background:#ffc857;color:#241800;font-size:12px;line-height:1}
.fwn-words{min-width:0;color:#fff;line-height:1.25;white-space:nowrap}.fwn-words b{display:block;font-size:16px;font-weight:700}.fwn-words>span{display:block;font-size:13.5px;color:var(--k);font-variant-numeric:tabular-nums}
.is-close .fwn-words b{font-size:14.5px;line-height:1.2}.is-close .fwn-words>span{font-size:13px;line-height:1.2}
.is-many .fwn-end-of .fwn-words{position:absolute;inset-inline-start:calc(var(--s) + var(--far) + 12px);inset-inline-end:0;display:flex;justify-content:space-between;gap:8px;line-height:1.2}.is-many .fwn-words b{font-size:13.5px}
.is-many .is-far.fwn-end-of{inset-inline-start:calc(var(--to) + var(--far))}.is-many .is-far .fwn-words{inset-inline-start:calc(var(--s) + 12px)}
.is-many .fwn-run.is-far svg{width:calc(var(--to) + var(--far) + var(--s)/2 - var(--home) + 20px)}
.fwn-key{display:flex;flex-wrap:wrap;gap:4px 16px;grid-column:2;margin-block-start:10px;font-size:13px;color:#fff}.fwn-key span{display:inline-flex;align-items:center;gap:7px}:is(.fwn-key,.fwn-words) i{display:inline-block;width:9px;height:9px;border-radius:50%;background:#ffc857}:is(.fwn-key,.fwn-words) .is-i{background:#5be3a0}.fwn-words i{width:7px;height:7px;margin-inline:5px 4px}
@container (max-width:820px){.fh-map:has(.fwn-fan){width:auto}.fwn-fan{--s:min(var(--sq),40px);--w:min(var(--wide),22px);--home:60px;--words:142px}.fwn-home{height:94px;border-radius:17px;font-size:18px;box-shadow:0 0 0 6px rgba(255,255,255,.18)}.fwn-key{margin-block-start:6px}
.fwn-end-of{gap:9px}.fwn-words>span{font-size:13px}.fwn-words b{font-size:15px}
/* Four or more: the names alone, then the squares alone. The list below has the rest. */
.fwn-fan.is-close:not(.is-many){--s:30px;--words:118px}.is-close:not(.is-many) .fwn-words>span{display:none}
.fwn-fan.is-many{--s:27px;--words:-8px;--far:44px}/* and still roads: calmer, and less to draw */
.is-many .fwn-end-of .fwn-words,.is-many .fwn-lane,.fh:has(.is-many) .fwn-key{display:none}}
/* The numbers are in the band, or in the list where it has no room for them. */
.fwn .fwn-n{display:none}@container (max-width:820px){.fwn:has(.is-close) .fwn-n{display:block}}
@container (max-width:330px){.fwn-fan{--home:54px}.fwn-fan:not(.is-close){--s:32px}}
@keyframes fwn-o{to{stroke-dashoffset:-22}}@keyframes fwn-i{to{stroke-dashoffset:22}}.fwn-o{animation:fwn-o 1.3s linear infinite}.fwn-i{animation:fwn-i 1.3s linear infinite}
@media (prefers-reduced-motion:reduce){.fwn-o,.fwn-i{animation:none}}
.fwn-logo{flex:none;display:grid;place-items:center;color:#fff;background:var(--c);box-shadow:inset 0 0 0 1px rgba(255,255,255,.22)}.fwn-mark{display:grid;place-items:center;width:100%;height:100%;color:var(--c)}.fwn-mark svg{width:56%;height:56%}.fwn-logo svg{width:58%;height:58%}
.fwn-grid{display:grid;grid-template-columns:minmax(0,244px) repeat(4,minmax(0,1fr)) 128px;align-items:center;gap:10px}
.fwn-cols{align-items:end;padding-bottom:12px;font-size:13.5px;font-weight:700;color:var(--n-mu);line-height:1.3}.fwn-cols h2{color:var(--n-tx)}
.fwn-net{border-top:1px solid var(--n-line)}.fwn-net .fwn-grid{padding:6px 0}
.fwn-who{display:flex;align-items:center;gap:10px;min-width:0}
.fwn-more{display:flex;align-items:center;gap:13px;min-width:0;min-height:52px;border:0;background:none;color:inherit;padding:0;text-align:start;cursor:pointer;font:inherit}.fwn-more b{display:block;font-size:16px;font-weight:700}.fwn-more small{display:block;font-size:13.5px;line-height:1.35;color:var(--n-mu)}.fwn-more small bdi{display:block}.fwn-more small span{white-space:nowrap}.fwn-more i{display:inline-block;width:8px;height:8px;margin-inline-end:4px;border-radius:50%;background:#d99a1c}.fwn-more .is-i{background:#1f9d63}
.fwn-chip{display:inline-flex;align-items:center;border-radius:999px;font-size:13px;font-weight:700;padding:4px 11px;white-space:nowrap}.fwn-chip.is-pro{background:var(--n-so);color:var(--n-os)}.fwn-chip.is-free{color:var(--n-mu);box-shadow:inset 0 0 0 1px var(--n-line)}
.fwn-can{justify-self:start;border-radius:999px;font-size:14px;font-weight:700;padding:5px 12px;white-space:nowrap}.fwn-can.is-y{background:var(--n-okbg);color:var(--n-ok)}.fwn-can.is-l,.fwn-can.is-p{background:var(--n-ambg);color:var(--n-am)}.fwn-can.is-n{color:var(--n-mu);margin-inline-start:-12px}
.fwn-lab{display:none;font-size:13px;color:var(--n-mu)}
.fwn-end{display:flex;justify-content:flex-end}
.fwn-on{display:inline-flex;align-items:center;gap:7px;min-height:44px;font-size:14.5px;font-weight:700;color:var(--n-ok);text-decoration:none}a.fwn-on{transition:color .15s}a.fwn-on:hover{color:var(--n-tx)}
.fwn-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;border-radius:999px;padding:0 17px;font:inherit;font-size:15px;font-weight:700;cursor:pointer;white-space:nowrap;background:var(--n-card);color:var(--n-tx);border:1.5px solid var(--n-line);text-decoration:none}.fwn-btn:hover{border-color:var(--n-mu)}
.fwn-btn.is-main{background:var(--n-ac);border-color:transparent;color:var(--n-on)}.fwn-btn.is-main:hover{filter:brightness(1.08)}.fwn-btn[disabled]{opacity:.6;cursor:default}.fwn-btn.is-bad{color:var(--danger-600)}.dark .fwn-btn.is-bad{color:var(--danger-400)}
.fwn a:focus-visible,.fwn button:focus-visible,.fwn input:focus-visible,.fwn select:focus-visible{outline:3px solid var(--n-ac);outline-offset:2px}
.fwn-soon{font-size:14.5px;font-weight:600;color:var(--n-mu)}
.fwn .fwn-text{padding:0 0 16px;padding-inline-start:53px;max-width:773px}
.fwn-light{display:flex;align-items:center;gap:22px}.fwn-light>svg{flex:none}.fwn-light>div{flex:1;min-width:0}.fwn-light ul{display:flex;gap:22px;margin-top:16px}
.fwn-light li{flex:1;min-width:0;display:flex;gap:11px}.fwn-light li b{display:block;font-size:15.5px}.fwn-light li div span{display:block;margin-top:3px;font-size:14.5px;line-height:1.45;color:var(--n-mu)}
.fwn-ico{flex:none;display:grid;place-items:center;width:38px;height:38px;border-radius:11px;background:var(--n-so);color:var(--n-os)}
.fwn{--n-out:#b45f00;--n-in:#0b7a4b}.dark .fwn{--n-out:#ffc857;--n-in:#5be3a0}
.fwn-dirs{position:relative;justify-self:start;min-width:0}.fwn-dirs.is-net{grid-column:span 2}
.fwn-way{display:inline-flex;align-items:center;gap:9px;min-height:44px;border-radius:999px;padding-inline:12px 13px;border:1.5px solid var(--n-line);background:var(--n-card);color:var(--n-tx);font:inherit;font-size:15px;font-weight:700;white-space:nowrap;cursor:pointer}.fwn-way:hover,.fwn-way[aria-expanded=true]{border-color:var(--n-mu)}.fwn-way.is-fixed{border-color:transparent;background:none;cursor:default;padding-inline:0}
.fwn-chev{color:var(--n-mu)}.fwn-ar{flex:none}.fwn-ar .is-out{stroke:var(--n-out)}.fwn-ar .is-in{stroke:var(--n-in)}[dir=rtl] .fwn-ar{transform:scaleX(-1)}
.fwn-menu{position:absolute;z-index:20;top:calc(100% + 8px);inset-inline-start:0;width:min(350px,calc(100cqw - 34px));padding:7px;border-radius:18px;background:var(--n-card);border:1px solid var(--n-line);box-shadow:0 18px 44px rgba(13,23,48,.24);text-align:start;scroll-margin:16px}.dark .fwn-menu{box-shadow:0 18px 44px rgba(0,0,0,.6)}.fwn-pairs .fwn-menu{inset-inline:auto 0}
.fwn-opt{display:flex;gap:12px;width:100%;min-height:44px;padding:11px 12px;border:0;border-radius:12px;background:none;color:inherit;font:inherit;text-align:start;cursor:pointer}.fwn-opt:focus{background:var(--n-so)}.fwn .fwn-opt:focus-visible{outline-offset:-3px}.fwn-opt>svg{flex:none;margin-top:1px}.fwn-opt>span{flex:1;min-width:0}.fwn-opt b{display:block;font-size:15.5px}.fwn-opt small{display:block;margin-top:2px;font-size:14px;line-height:1.42;color:var(--n-mu)}.fwn-ck{color:var(--n-ac)}
.fwn-ask{padding:11px 12px 9px}.fwn-ask b{display:block;font-size:16px}.fwn .fwn-ask p{margin-top:5px;font-size:14.5px;line-height:1.45;color:var(--n-mu)}.fwn-ask .fwn-row{margin-top:13px}
.fwn-pairs{margin:8px 0 14px;margin-inline-start:53px;border:1px solid var(--n-line);border-radius:16px;background:var(--n-field)}
.fwn-pairs li,.fwn-pairs-h{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) 158px;gap:14px;align-items:center;padding:6px 16px}.fwn-pairs li{border-top:1px solid var(--n-line);font-size:15.5px}.fwn-pairs-h{font-size:13.5px;font-weight:700;color:var(--n-mu);padding-block:10px 8px}
.fwn-pairs li b,.fwn-pairs li>span{overflow-wrap:anywhere}.fwn-pairs li>span{color:var(--n-mu)}
.fwn-pairs-f{display:flex;flex-wrap:wrap;gap:4px 18px;padding:4px 16px;border-top:1px solid var(--n-line)}.fwn-pairs-f>*{display:inline-flex;align-items:center;min-height:44px;font:inherit;font-size:15px;font-weight:700;color:var(--n-ac);background:none;border:0;padding:0;text-decoration:none;cursor:pointer}.fwn-pairs-f>*{transition:color .15s}.fwn-pairs-f>*:hover{color:var(--n-tx)}.fwn-text a{color:var(--n-ac);font-weight:700}
@container (max-width:850px){
 .fwn-card{padding:18px 16px}.fwn-cols{display:block;padding-bottom:12px}.fwn-cols span{display:none}
 .fwn-net .fwn-grid{display:flex;flex-wrap:wrap;padding:8px 0;gap:10px}.fwn-who{flex:1 1 calc(100% - 140px)}.fwn-who .fwn-chip{margin-inline-start:auto}
 .fwn-net .fwn-cell{display:none;order:9;flex:0 0 calc(50% - 5px);flex-direction:column;gap:5px;align-items:flex-start}.fwn-net.is-open .fwn-cell{display:flex}.fwn-lab{display:block}.fwn-can.is-n{margin-inline-start:0;padding-inline:0}
 .fwn .fwn-text{padding-inline-start:0;padding-top:4px}
 .fwn-net .fwn-dirs.is-net{order:8;flex:1 1 100%;padding-inline-start:53px}
 .fwn-pairs{margin-inline-start:0}.fwn-pairs-h{display:none}.fwn-pairs li{grid-template-columns:minmax(0,1fr) auto;gap:0 10px;padding:9px 12px}.fwn-pairs li:first-child{border-top:0}.fwn-pairs li b{grid-area:1/1;align-self:end}.fwn-pairs li>span{grid-area:2/1;align-self:start;font-size:14.5px}.fwn-pairs li .fwn-dirs{grid-area:1/2/3/3;align-self:center}
 .fwn-light{flex-wrap:wrap}.fwn-light>div{display:contents}.fwn-light .fwn-lt{flex:1 1 180px;min-width:0}.fwn-light ul{flex-direction:column;gap:16px;flex-basis:100%;margin:0}
}
@container (max-width:330px){.fwn-net .fwn-who{flex:1 1 100%}.fwn-net .fwn-end{order:9;flex:1 1 100%;justify-content:flex-start;padding-inline-start:53px}.fwn-pairs li{grid-template-columns:minmax(0,1fr);gap:0}.fwn-pairs li b,.fwn-pairs li>span,.fwn-pairs li .fwn-dirs{grid-area:auto;justify-self:start}.fwn-pairs li .fwn-dirs{margin-top:7px}.fwn-pairs .fwn-menu{inset-inline:0 auto}}
/* setting one up */
/* the pairs, by their card's own width: one line, or tag and channel over direction, or a line each */
.fwn-prs{container-type:inline-size;display:flex;flex-direction:column;gap:14px}
.fwn-pr{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) 44px;gap:10px;align-items:end}.fwn-pr+.fwn-pr{border-top:1px solid var(--n-line);padding-top:14px}
.fwn-fd{display:flex;flex-direction:column;gap:5px;min-width:0}.fwn-fd .fwn-in{flex:none;unicode-bidi:plaintext}.fwn-fd>label,.fwn-fd>.fwn-fl{font-size:14px;font-weight:700;color:var(--n-mu)}
.fwn-fd.is-way{grid-row:2;grid-column:1/3;flex-direction:row;align-items:center;gap:12px}.fwn-pr .fwn-x{grid-row:1;grid-column:3}
@container (min-width:640px){.fwn-pr{grid-template-columns:minmax(0,1fr) minmax(0,1fr) 160px 44px}.fwn-fd.is-way{grid-row:1;grid-column:3;flex-direction:column;align-items:flex-start;gap:5px}.fwn-pr .fwn-x{grid-column:4}}
@container (max-width:430px){.fwn-pr{grid-template-columns:minmax(0,1fr) 44px}.fwn-fd,.fwn-fd.is-way{grid-column:1/3;grid-row:auto;flex-direction:row;align-items:center;gap:10px}.fwn-fd.is-way{grid-column:1}.fwn-fd>label,.fwn-fd>.fwn-fl{flex:0 0 70px}.fwn-fd .fwn-in{flex:1}.fwn-pr .fwn-x{grid-row:3;grid-column:2}.fwn-pr .fwn-menu{inset-inline:-80px auto;width:min(340px,100cqw)}}
@container (max-width:300px){.fwn-fd,.fwn-fd.is-way{flex-wrap:wrap;gap:4px}.fwn-fd>label,.fwn-fd>.fwn-fl{flex:0 0 100%}.fwn-pr .fwn-menu{inset-inline:0 auto}}
.fwn-back{font-size:15px;font-weight:700;color:var(--n-ac);text-decoration:none;align-self:flex-start;min-height:28px}
.fwn-two{display:flex;gap:18px;align-items:flex-start}.fwn-two>:first-child{flex:1.25;min-width:0;display:flex;flex-direction:column;gap:18px}.fwn-two>:last-child{flex:1;min-width:0;display:flex;flex-direction:column;gap:18px}
.fwn-stack{display:flex;flex-direction:column;gap:12px}
.fwn-in{flex:1;min-width:0;width:100%;height:46px;border:1px solid var(--n-line);border-radius:11px;background:var(--n-field);color:var(--n-tx);font:inherit;font-size:16px;padding:0 12px}.fwn-stack>.fwn-in{flex:none}select.fwn-in{appearance:none;padding-inline:10px 24px;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%238a94a6' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-size:16px;background-position:right 7px center;text-overflow:ellipsis}[dir=rtl] select.fwn-in{background-position:left 7px center}
.fwn-in option{background:var(--n-card);color:var(--n-tx)}
.fwn-x{flex:none;display:grid;place-items:center;width:44px;height:44px;border:0;border-radius:11px;background:none;color:var(--n-mu);cursor:pointer}.fwn-x:hover{background:var(--n-field);color:var(--n-tx)}
.fwn-sw{display:flex;align-items:center;gap:14px}.fwn-sw>div{flex:1;min-width:0}.fwn-sw h3{font-size:16px;font-weight:800}.fwn-sw p{margin-top:4px}.fwn-sw+.fwn-sw{border-top:1px solid var(--n-line);margin-top:16px;padding-top:16px}
.fwn-switch{flex:none;display:grid;place-items:center;width:50px;height:44px;border:0;background:none;padding:0;cursor:pointer}.fwn-switch i{position:relative;display:block;width:50px;height:30px;border-radius:99px;background:var(--n-off);transition:background .15s}.fwn-switch i::after{content:'';position:absolute;top:2px;inset-inline-start:2px;width:26px;height:26px;border-radius:50%;background:#fff;transition:inset-inline-start .15s}.fwn-switch[aria-checked=true] i{background:#0b7a4b}.fwn-switch[aria-checked=true] i::after{inset-inline-start:22px}
.fwn-tests{display:flex;flex-direction:column;gap:3px;margin-top:12px!important}.fwn-tests li{display:flex;align-items:center;gap:12px;min-height:42px;font-size:15.5px}.fwn-tests li>span{flex:none;display:grid;place-items:center;width:28px;height:28px;border-radius:50%;background:#8a94a6;color:#fff}.fwn-tests .is-done>span{background:#0b7a4b}.fwn-tests .is-now>span{background:#ffc857;animation:fwn-p 1s ease-in-out infinite alternate}@keyframes fwn-p{to{opacity:.45}}@media (prefers-reduced-motion:reduce){.fwn-tests .is-now>span{animation:none}}
.fwn-good,.fwn-badly{border-radius:14px;font-size:15.5px;font-weight:700;padding:13px 16px!important;line-height:1.45}.fwn-good{background:#d8f3e5;color:#0b4f31}.fwn-badly{background:#fde2e1;color:#7a1616}.dark .fwn-good{background:#123a2a;color:#a8f0cb}.dark .fwn-badly{background:#45191a;color:#ffc9c5}
.fwn-warn{margin-top:12px!important;border-radius:14px;font-size:15px;line-height:1.45;padding:11px 14px!important;background:var(--n-ambg);color:var(--n-am)}
.fwn-do a{text-decoration:underline;text-underline-offset:2px}.fwn-do{display:flex;flex-direction:column;gap:14px;counter-reset:d}.fwn-do li{display:flex;gap:12px;font-size:15.5px;line-height:1.5}.fwn-do li::before{counter-increment:d;content:counter(d);flex:none;display:grid;place-items:center;width:28px;height:28px;border-radius:50%;background:var(--n-so);color:var(--n-os);font-weight:800;font-size:14px}.fwn-do a{color:var(--n-ac);font-weight:700}
.fwn-err{color:var(--danger-600);font-weight:600;font-size:14.5px}.dark .fwn-err{color:var(--danger-400)}
.fwn-row{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
@container (max-width:760px){.fwn-two{flex-direction:column;align-items:stretch}.fwn-two>*{flex:none!important;width:100%}}
</style>
