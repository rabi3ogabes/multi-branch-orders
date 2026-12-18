<style>
:root{--bg:#FAF8F5;--card:#FFF;--ink:#17150F;--muted:#6B655B;--line:#ECE6DC;--soft:color-mix(in srgb,var(--brand) 10%,var(--bg));color-scheme:light dark}
@media (prefers-color-scheme:dark){:root{--bg:#0F0E0C;--card:#1A1916;--ink:#F3F0EA;--muted:#A8A296;--line:#2B2925;--soft:color-mix(in srgb,var(--brand) 18%,var(--bg))}}
*{box-sizing:border-box}
html{-webkit-text-size-adjust:100%;scroll-padding-top:64px;scroll-behavior:smooth}
body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Arabic","Geeza Pro",Tahoma,sans-serif;-webkit-font-smoothing:antialiased;-webkit-tap-highlight-color:transparent}
[dir=rtl] body{line-height:1.7}
a{color:inherit}
img{display:block;max-width:100%}
.wrap{max-width:760px;margin-inline:auto;padding-inline:20px}
.top{display:flex;align-items:center;justify-content:space-between;gap:12px;padding-block:14px}
.mark{display:inline-flex;align-items:center;gap:8px;font-weight:700;letter-spacing:-.01em;text-decoration:none}
.pill{font-size:14px;padding:6px 14px;border:1px solid var(--line);border-radius:999px;text-decoration:none;background:var(--card)}
.hero{background:linear-gradient(180deg,var(--soft),var(--bg));padding-bottom:28px}
.id{display:flex;gap:16px;align-items:center;margin-top:10px}
.logo{width:76px;height:76px;flex:none;border-radius:22px;object-fit:cover;background:var(--card);box-shadow:0 1px 2px rgb(0 0 0/.06),0 10px 28px -14px rgb(0 0 0/.3)}
.mono{display:grid;place-items:center;background:var(--brand);color:var(--on-brand);font-size:30px;font-weight:700}
h1{font-size:clamp(26px,6.4vw,38px);line-height:1.15;margin:0;letter-spacing:-.02em;text-wrap:balance}
.lead{color:var(--muted);margin:6px 0 0;text-wrap:pretty}
.facts{display:flex;flex-wrap:wrap;gap:8px;margin:18px 0 0;padding:0;list-style:none;font-size:14px}
.facts li{background:var(--card);border:1px solid var(--line);border-radius:999px;padding:6px 12px}
.facts a{text-decoration:none;font-weight:600}
.cats{position:sticky;top:0;z-index:2;background:color-mix(in srgb,var(--bg) 86%,transparent);backdrop-filter:saturate(1.5) blur(14px);-webkit-backdrop-filter:saturate(1.5) blur(14px);border-bottom:1px solid var(--line)}
.cats ol{display:flex;gap:8px;overflow-x:auto;max-width:760px;margin:0 auto;padding:10px 20px;list-style:none;scrollbar-width:none;overscroll-behavior-x:contain}
.cats a{display:block;white-space:nowrap;padding:7px 14px;border-radius:999px;font-size:14px;font-weight:600;text-decoration:none;background:var(--card);border:1px solid var(--line)}
section{padding-top:24px}
h2{font-size:20px;margin:0 0 12px;letter-spacing:-.01em}
.items{display:grid;gap:12px;margin:0;padding:0;list-style:none}
.item{display:flex;gap:14px;align-items:flex-start;background:var(--card);border:1px solid var(--line);border-radius:18px;padding:14px}
.item>div{flex:1;min-width:0}
h3{font-size:16px;margin:0 0 4px;line-height:1.35}
.desc{color:var(--muted);font-size:14px;margin:0 0 8px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.price{font-weight:700;font-variant-numeric:tabular-nums}
.out{opacity:.55}
.badge{margin-inline-start:8px;font-size:12px;font-weight:600;color:var(--muted);border:1px solid var(--line);border-radius:999px;padding:1px 8px}
.thumb{width:96px;height:96px;flex:none;border-radius:14px;object-fit:cover;background:var(--soft)}
.box{margin-block:28px 0;background:var(--card);border:1px solid var(--line);border-radius:18px;padding:16px 18px}
.box h2{font-size:17px}
table{width:100%;border-collapse:collapse;font-size:14px}
td{padding:7px 0;border-top:1px solid var(--line)}
tr:first-child td{border-top:0}
td+td{text-align:end;color:var(--muted)}
footer{padding-block:32px 44px;color:var(--muted);font-size:13px;text-align:center}
.grid{display:grid;gap:12px;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));margin:0;padding:0;list-style:none}
.card{display:flex;gap:14px;align-items:center;height:100%;padding:14px;background:var(--card);border:1px solid var(--line);border-radius:20px;text-decoration:none;transition:transform .25s cubic-bezier(.2,.8,.2,1),box-shadow .25s}
.card .logo{width:58px;height:58px;border-radius:16px}
.card .mono{font-size:22px}
.card strong{display:block;font-size:16px}
.card span{color:var(--muted);font-size:14px}
.empty{padding:48px 0;color:var(--muted);text-align:center}
.center{min-height:72vh;display:grid;place-content:center;justify-items:center;text-align:center;padding:24px}
.big{font-size:84px;font-weight:800;letter-spacing:-.05em;line-height:1;color:var(--brand)}
.btn{display:inline-block;margin-top:22px;padding:12px 24px;border-radius:999px;background:var(--brand);color:var(--on-brand);text-decoration:none;font-weight:600}
.spin{width:30px;height:30px;border:3px solid var(--line);border-top-color:var(--brand);border-radius:50%;animation:spin .8s linear infinite;margin-bottom:14px}
@keyframes spin{to{transform:rotate(1turn)}}
:focus-visible{outline:2px solid var(--brand);outline-offset:2px}
@media (hover:hover){.cats a:hover{background:var(--brand);border-color:var(--brand);color:var(--on-brand)}.card:hover{transform:translateY(-2px);box-shadow:0 14px 30px -18px rgb(0 0 0/.4)}}
@media (min-width:640px){.item{padding:16px}.thumb{width:112px;height:112px}}
@media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important;scroll-behavior:auto!important}}
#app:empty{display:none}
</style>
