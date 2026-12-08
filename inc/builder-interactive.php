<?php
/**
 * Runtime for the GenD Builder's interactive blocks (owner 2026-12-01): Accordion (.gs-acc), Tabs (.gs-tabs),
 * Carousel (.gs-car) and Animated text ([data-gsx-text]). Settings live on the blocks as data attributes and
 * --gsx-* CSS variables (set in the builder); this file draws and runs them on the site.
 *
 * Loaded only on pages that use them. The builder canvas gets the styles only: there every item, panel and slide
 * shows so each can be edited.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The styles. */
function gend_society_bix_css() {
	$bd = 'var(--gsx-bd,rgba(127,127,127,.28))';
	return ''
	// Accordion.
	. '.gs-acc{display:flex!important;flex-direction:column!important;gap:var(--gsx-gap,10px)!important;width:100%}'
	. '.gs-acc__item{border:var(--gsx-bw,1px) solid ' . $bd . ';border-radius:var(--gsx-r,14px);background:var(--gsx-bbg,transparent);overflow:hidden;padding:0!important;gap:0!important}'
	. '.gs-acc--boxed{gap:0!important;border:var(--gsx-bw,1px) solid ' . $bd . ';border-radius:var(--gsx-r,14px);overflow:hidden}.gs-acc--boxed>.gs-acc__item{border:0;border-radius:0}.gs-acc--boxed>.gs-acc__item+.gs-acc__item{border-top:var(--gsx-bw,1px) solid ' . $bd . '}'
	. '.gs-acc--flush>.gs-acc__item{border-width:0 0 var(--gsx-bw,1px);border-radius:0;background:none}.gs-acc--minimal>.gs-acc__item{border:0;background:none}'
	. '.gs-acc__head{position:relative;margin:0!important;padding:var(--gsx-hp,16px) calc(var(--gsx-hp,16px) + 30px) var(--gsx-hp,16px) var(--gsx-hp,16px)!important;font-size:var(--gsx-fs,17px)!important;font-weight:var(--gsx-fw,600)!important;line-height:1.35!important;background:var(--gsx-hbg,transparent);color:var(--gsx-hfg,inherit)!important;cursor:pointer;user-select:none;transition:background var(--gsx-dur,250ms),color var(--gsx-dur,250ms)}'
	. '.gs-acc__head:focus-visible{outline:2px solid var(--gsx-ac,#b608c9);outline-offset:-2px}'
	. '[data-gs-acc-iconpos=left]>.gs-acc__item>.gs-acc__head{padding-left:calc(var(--gsx-hp,16px) + 30px)!important;padding-right:var(--gsx-hp,16px)!important}'
	. '.gs-acc__head::after{content:"";position:absolute;right:var(--gsx-hp,16px);top:50%;width:9px;height:9px;border-right:2px solid var(--gsx-ac,currentColor);border-bottom:2px solid var(--gsx-ac,currentColor);transform:translateY(-70%) rotate(45deg);transition:transform var(--gsx-dur,250ms)}'
	. '[data-gs-acc-iconpos=left]>.gs-acc__item>.gs-acc__head::after{right:auto;left:var(--gsx-hp,16px)}'
	. '.gs-acc__item.is-open>.gs-acc__head::after{transform:translateY(-25%) rotate(-135deg)}'
	. '[data-gs-acc-icon=plus]>.gs-acc__item>.gs-acc__head::after,[data-gs-acc-icon=arrow]>.gs-acc__item>.gs-acc__head::after{content:"+";border:0;width:auto;height:auto;font-size:22px;line-height:1;color:var(--gsx-ac,currentColor);transform:translateY(-50%)}'
	. '[data-gs-acc-icon=plus]>.gs-acc__item.is-open>.gs-acc__head::after{content:"\2212"}'
	. '[data-gs-acc-icon=arrow]>.gs-acc__item>.gs-acc__head::after{content:"\2192";font-size:18px}[data-gs-acc-icon=arrow]>.gs-acc__item.is-open>.gs-acc__head::after{transform:translateY(-50%) rotate(90deg)}'
	. '[data-gs-acc-icon=none]>.gs-acc__item>.gs-acc__head::after{display:none}[data-gs-acc-icon=none]>.gs-acc__item>.gs-acc__head{padding:var(--gsx-hp,16px)!important}'
	. '.gs-acc__item.is-open>.gs-acc__head{background:var(--gsx-abg,var(--gsx-hbg,transparent));color:var(--gsx-afg,var(--gsx-hfg,inherit))!important}'
	// The answer has its own top padding (owner 2026-12-08) so its text never sits on the question's edge.
	. '.gs-acc__body{padding:calc(var(--gsx-hp,16px)*.5) var(--gsx-hp,16px) var(--gsx-bp,16px)!important;color:var(--gsx-bfg,inherit)}'
	. 'html.gsx-on .gs-acc.gsx-ready>.gs-acc__item:not(.is-open)>.gs-acc__body{display:none!important}'
	. 'html.gsx-on .gs-acc.gsx-ready>.gs-acc__item.is-open>.gs-acc__body{animation:gsxIn var(--gsx-dur,250ms) ease both}'
	. '@keyframes gsxIn{from{opacity:0;transform:translateY(-6px)}}@keyframes gsxFade{from{opacity:0}}'
	// Tabs.
	. '.gs-tabs{display:flex!important;flex-direction:column!important;gap:var(--gsx-gap,16px)!important;width:100%}'
	. '.gs-tabs__nav{display:flex;flex-wrap:wrap;gap:8px}[data-gs-tabs-align=center]>.gs-tabs__nav{justify-content:center}[data-gs-tabs-align=right]>.gs-tabs__nav{justify-content:flex-end}[data-gs-tabs-align=stretch]>.gs-tabs__nav>.gs-tabs__btn{flex:1}'
	. '.gs-tabs__btn{appearance:none;cursor:pointer;font:inherit;font-size:var(--gsx-fs,15px);font-weight:var(--gsx-fw,600);line-height:1.2;padding:calc(var(--gsx-hp,14px)*.7) var(--gsx-hp,18px);border:var(--gsx-bw,1px) solid ' . $bd . ';border-radius:var(--gsx-r,999px);background:var(--gsx-hbg,transparent);color:var(--gsx-hfg,inherit);transition:all var(--gsx-dur,250ms)}'
	. '.gs-tabs__btn:focus-visible{outline:2px solid var(--gsx-ac,#b608c9);outline-offset:2px}'
	. '.gs-tabs__btn.is-active,.gs-tabs:not(.gsx-ready)>.gs-tabs__nav>.gs-tabs__btn:first-child{background:var(--gsx-abg,var(--gsx-ac,#b608c9));color:var(--gsx-afg,#fff);border-color:transparent}'
	. '.gs-tabs--underline>.gs-tabs__nav{gap:4px;border-bottom:var(--gsx-bw,1px) solid ' . $bd . '}.gs-tabs--underline>.gs-tabs__nav>.gs-tabs__btn{border:0;border-radius:0;background:none;border-bottom:2px solid transparent;margin-bottom:-1px}'
	. '.gs-tabs--underline>.gs-tabs__nav>.gs-tabs__btn.is-active,.gs-tabs--underline:not(.gsx-ready)>.gs-tabs__nav>.gs-tabs__btn:first-child{background:none;color:var(--gsx-afg,inherit);border-bottom-color:var(--gsx-ac,#b608c9)}'
	. '.gs-tabs--boxed{gap:0!important}.gs-tabs--boxed>.gs-tabs__nav{gap:4px}.gs-tabs--boxed>.gs-tabs__nav>.gs-tabs__btn{border-radius:var(--gsx-r,12px) var(--gsx-r,12px) 0 0;border-bottom:0}'
	. '.gs-tabs--boxed>.gs-tabs__panel{border:var(--gsx-bw,1px) solid ' . $bd . ';border-radius:0 var(--gsx-r,12px) var(--gsx-r,12px) var(--gsx-r,12px);padding:var(--gsx-bp,24px)!important}'
	. '.gs-tabs--segmented>.gs-tabs__nav{align-self:flex-start;padding:4px;gap:4px;border-radius:var(--gsx-r,999px);background:var(--gsx-hbg,rgba(127,127,127,.14))}.gs-tabs--segmented>.gs-tabs__nav>.gs-tabs__btn{border:0;background:none}'
	. '.gs-tabs--segmented[data-gs-tabs-align=center]>.gs-tabs__nav{align-self:center}.gs-tabs--segmented[data-gs-tabs-align=right]>.gs-tabs__nav{align-self:flex-end}.gs-tabs--segmented[data-gs-tabs-align=stretch]>.gs-tabs__nav{align-self:stretch}'
	. '[data-gs-tabs-pos=left]{flex-direction:row!important;align-items:flex-start}[data-gs-tabs-pos=left]>.gs-tabs__nav{flex-direction:column;flex:0 0 220px}[data-gs-tabs-pos=left]>.gs-tabs__panel{flex:1;min-width:0}'
	. '@media (max-width:767px){[data-gs-tabs-pos=left]{flex-direction:column!important}[data-gs-tabs-pos=left]>.gs-tabs__nav{flex-direction:row;flex:none}[data-gs-tabs-scroll=yes]>.gs-tabs__nav{flex-wrap:nowrap;overflow-x:auto;scrollbar-width:none}[data-gs-tabs-scroll=yes]>.gs-tabs__nav>.gs-tabs__btn{flex:none;white-space:nowrap}}'
	. '.gs-tabs__btn{display:inline-flex;align-items:center;justify-content:center;gap:10px}.gs-tabs__img{width:var(--gsx-is,28px);height:var(--gsx-is,28px);object-fit:cover;border-radius:calc(var(--gsx-is,28px) / 4);flex:none}'
	. '[data-gs-tabs-img=top]>.gs-tabs__nav>.gs-tabs__btn{flex-direction:column}'
	. '[data-gs-tabs-img=only]>.gs-tabs__nav>.gs-tabs__btn .gs-tabs__img+.gs-tabs__label{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}'
	. '[data-gs-tabs-img=cover]>.gs-tabs__nav>.gs-tabs__btn{flex-direction:column;padding:8px 8px 12px;border-radius:calc(var(--gsx-r,16px) * .8)}[data-gs-tabs-img=cover]>.gs-tabs__nav>.gs-tabs__btn .gs-tabs__img{width:var(--gsx-is,140px);height:calc(var(--gsx-is,140px) * .62);border-radius:calc(var(--gsx-r,16px) * .6)}'
	. '.gs-tabs__panel{padding:var(--gsx-bp,0)!important;background:var(--gsx-bbg,transparent);color:var(--gsx-bfg,inherit)}'
	. 'html.gsx-on .gs-tabs.gsx-ready>.gs-tabs__panel:not(.is-active){display:none!important}'
	. 'html.gsx-on .gs-tabs.gsx-ready[data-gs-tabs-anim=fade]>.gs-tabs__panel.is-active{animation:gsxFade var(--gsx-dur,300ms) ease both}html.gsx-on .gs-tabs.gsx-ready[data-gs-tabs-anim=slide]>.gs-tabs__panel.is-active{animation:gsxIn var(--gsx-dur,300ms) ease both}'
	// Builder canvas: every panel and slide labelled and editable.
	. '.gsb-editing .gs-tabs__panel,.gsb-editing .gs-car__slide{position:relative;outline:1px dashed rgba(182,8,201,.5);outline-offset:4px}'
	. '.gsb-editing .gs-tabs__panel::before,.gsb-editing .gs-car__slide::before{content:attr(data-label);position:absolute;top:-10px;left:10px;z-index:2;padding:0 6px;border-radius:6px;background:#b608c9;color:#fff;font:600 10px/16px Inter,system-ui,sans-serif;letter-spacing:.04em;text-transform:uppercase}'
	// Carousel.
	. '.gs-car{position:relative;width:100%}'
	. '.gs-car:not(.gsx-ready){display:grid!important;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:var(--gsx-gap,16px)!important}'
	. '.gs-car.gsx-ready{display:block!important;padding:0!important}'
	. '.gs-car__viewport{overflow:hidden;border-radius:var(--gsx-r,18px);touch-action:pan-y}'
	. '.gs-car__track{display:flex;gap:var(--gsx-gap,16px);transition:transform var(--gsx-speed,550ms) cubic-bezier(.22,.8,.2,1);will-change:transform}'
	. '.gs-car.gsx-ready .gs-car__slide{flex:0 0 calc((100% - var(--gsx-gap,16px) * (var(--gsx-per,1) - 1)) / var(--gsx-per,1));min-width:0;height:var(--gsx-h,auto);border-radius:var(--gsx-r,18px);overflow:hidden;box-sizing:border-box}'
	. '.gs-car--fade .gs-car__track{display:grid;transform:none!important}'
	. '.gs-car--fade.gsx-ready .gs-car__slide{grid-area:1/1;width:100%;flex:none;opacity:0;visibility:hidden;transition:opacity var(--gsx-speed,550ms),transform var(--gsx-speed,550ms),visibility 0s linear var(--gsx-speed,550ms)}'
	. '.gs-car--fade.gsx-ready .gs-car__slide.is-active{opacity:1;visibility:visible;transition:opacity var(--gsx-speed,550ms),transform var(--gsx-speed,550ms)}'
	. '.gs-car--zoom.gsx-ready .gs-car__slide{transform:scale(1.06)}.gs-car--zoom.gsx-ready .gs-car__slide.is-active{transform:none}'
	. '.gs-car--coverflow.gsx-ready .gs-car__slide{transition:transform var(--gsx-speed,550ms),opacity var(--gsx-speed,550ms);transform:scale(.88);opacity:.55}.gs-car--coverflow.gsx-ready .gs-car__slide.is-active{transform:none;opacity:1}'
	. '.gs-car__arrow{position:absolute;top:50%;z-index:3;display:grid;place-items:center;width:var(--gsx-as,44px);height:var(--gsx-as,44px);padding:0;transform:translateY(-50%);border:0;border-radius:50%;background:var(--gsx-ab,rgba(10,12,20,.6));color:var(--gsx-af,#fff);font-size:calc(var(--gsx-as,44px) * .62);line-height:1;cursor:pointer;backdrop-filter:blur(6px);transition:transform .2s}'
	. '.gs-car__arrow:hover{transform:translateY(-50%) scale(1.08)}.gs-car__arrow--prev{left:12px}.gs-car__arrow--next{right:12px}'
	. '[data-gs-car-arrowpos=outside]>.gs-car__arrow--prev{left:calc(var(--gsx-as,44px) * -1 - 10px)}[data-gs-car-arrowpos=outside]>.gs-car__arrow--next{right:calc(var(--gsx-as,44px) * -1 - 10px)}'
	. '[data-gs-car-arrowstyle=square] .gs-car__arrow{border-radius:12px}[data-gs-car-arrowstyle=plain] .gs-car__arrow{background:none;backdrop-filter:none}'
	. '.gs-car__below{display:flex;align-items:center;justify-content:center;gap:12px;margin-top:14px}.gs-car__below .gs-car__arrow{position:static;transform:none}.gs-car__below .gs-car__arrow:hover{transform:scale(1.08)}.gs-car__below .gs-car__dots{margin:0}'
	. '.gs-car__dots{display:flex;flex-wrap:wrap;justify-content:center;gap:8px;margin-top:14px}'
	. '.gs-car__dots button{width:9px;height:9px;padding:0;border:0;border-radius:50%;background:var(--gsx-dot,rgba(127,127,127,.45));cursor:pointer;transition:all .25s}.gs-car__dots button.is-active{background:var(--gsx-dota,#b608c9);transform:scale(1.25)}'
	. '.gs-car__dots--lines button{width:26px;height:4px;border-radius:4px}.gs-car__dots--lines button.is-active{width:40px;transform:none}'
	. '.gs-car__dots--thumbs button{width:64px;height:44px;border-radius:8px;background-size:cover;background-position:center;opacity:.5;outline:2px solid transparent;outline-offset:2px;font:600 12px Inter,sans-serif;color:#fff}.gs-car__dots--thumbs button.is-active{opacity:1;outline-color:var(--gsx-dota,#b608c9);transform:none}'
	. '.gs-car__count{position:absolute;right:14px;bottom:12px;z-index:3;padding:4px 10px;border-radius:999px;background:var(--gsx-ab,rgba(10,12,20,.6));color:var(--gsx-af,#fff);font:600 12px/1.4 Inter,system-ui,sans-serif}'
	. '.gs-car__progress{height:3px;margin-top:12px;border-radius:3px;overflow:hidden;background:var(--gsx-dot,rgba(127,127,127,.3))}.gs-car__progress i{display:block;width:0;height:100%;background:var(--gsx-dota,#b608c9)}'
	// Animated text.
	. '.gsx-u{display:inline-block;white-space:pre}'
	. 'html.gsx-on [data-gsx-text=words]:not(.gsx-go),html.gsx-on [data-gsx-text=letters]:not(.gsx-go),html.gsx-on [data-gsx-text=blur]:not(.gsx-go){visibility:hidden}'
	. '[data-gsx-text=words].gsx-go .gsx-u{animation:gsxWord calc(.6s * var(--gsx-k,1)) cubic-bezier(.2,.8,.2,1) both;animation-delay:calc(var(--i) * 90ms * var(--gsx-k,1))}@keyframes gsxWord{from{opacity:0;transform:translateY(.4em);filter:blur(4px)}}'
	. '[data-gsx-text=letters].gsx-go .gsx-u{animation:gsxLetter calc(.5s * var(--gsx-k,1)) cubic-bezier(.2,.8,.2,1) both;animation-delay:calc(var(--i) * 35ms * var(--gsx-k,1))}@keyframes gsxLetter{from{opacity:0;transform:translateY(.8em) rotate(8deg)}}'
	. '[data-gsx-text=wave].gsx-go .gsx-u{animation:gsxWave calc(1.4s * var(--gsx-k,1)) ease-in-out infinite;animation-delay:calc(var(--i) * 60ms)}[data-gsx-text=wave][data-gsx-loop=no].gsx-go .gsx-u{animation-iteration-count:1}@keyframes gsxWave{0%,60%,100%{transform:none}30%{transform:translateY(-.25em)}}'
	. '[data-gsx-text=blur].gsx-go{animation:gsxBlur calc(1s * var(--gsx-k,1)) ease both}@keyframes gsxBlur{from{opacity:0;filter:blur(12px);letter-spacing:.12em}}'
	. '[data-gsx-text=shimmer]{background:linear-gradient(100deg,var(--gsx-c1,#b608c9) 20%,var(--gsx-c2,#6ec1e4) 40%,var(--gsx-c1,#b608c9) 60%);background-size:200% 100%;-webkit-background-clip:text;background-clip:text;color:transparent!important;-webkit-text-fill-color:transparent}'
	. '[data-gsx-text=shimmer].gsx-go{animation:gsxShim calc(3s * var(--gsx-k,1)) linear infinite}[data-gsx-text=shimmer][data-gsx-loop=no].gsx-go{animation-iteration-count:1}@keyframes gsxShim{to{background-position:-200% 0}}'
	. '[data-gsx-text=highlight]{background-image:linear-gradient(transparent 58%,var(--gsx-c1,rgba(182,8,201,.45)) 58%,var(--gsx-c1,rgba(182,8,201,.45)) 92%,transparent 92%);background-repeat:no-repeat;background-size:0% 100%;-webkit-box-decoration-break:clone;box-decoration-break:clone}'
	. '[data-gsx-text=highlight].gsx-go{animation:gsxMark calc(1.1s * var(--gsx-k,1)) cubic-bezier(.2,.8,.2,1) forwards}[data-gsx-text=highlight][data-gsx-loop=yes].gsx-go{animation:gsxMark2 calc(3s * var(--gsx-k,1)) ease-in-out infinite}'
	. '@keyframes gsxMark{to{background-size:100% 100%}}@keyframes gsxMark2{0%{background-size:0% 100%}40%,80%{background-size:100% 100%}100%{background-size:0% 100%}}'
	. '.gsx-caret{display:inline-block;width:.08em;height:1em;margin-left:.06em;vertical-align:-.12em;background:var(--gsx-c1,currentColor);animation:gsxCaret 1s steps(1) infinite}@keyframes gsxCaret{50%{opacity:0}}'
	. '.gsx-rot{display:inline-block;color:var(--gsx-c1,inherit);transition:opacity calc(.3s * var(--gsx-k,1)),transform calc(.3s * var(--gsx-k,1))}.gsx-rot.is-out{opacity:0;transform:translateY(-.4em)}.gsx-rot.is-in{animation:gsxIn .35s ease}'
	. '[data-gsx-text=glitch]{position:relative}[data-gsx-text=glitch].gsx-go::before,[data-gsx-text=glitch].gsx-go::after{content:attr(data-gsx-t);position:absolute;inset:0;pointer-events:none}'
	. '[data-gsx-text=glitch].gsx-go::before{color:var(--gsx-c1,#ff2bd6);clip-path:inset(0 0 58% 0);animation:gsxG1 calc(2.4s * var(--gsx-k,1)) steps(2) infinite}[data-gsx-text=glitch].gsx-go::after{color:var(--gsx-c2,#21e6ff);clip-path:inset(55% 0 0 0);animation:gsxG2 calc(2.4s * var(--gsx-k,1)) steps(2) infinite}'
	. '[data-gsx-text=glitch][data-gsx-loop=no].gsx-go::before,[data-gsx-text=glitch][data-gsx-loop=no].gsx-go::after{animation-iteration-count:2}'
	. '@keyframes gsxG1{0%,84%,100%{transform:none;opacity:0}86%{transform:translate(-3px,-1px);opacity:1}90%{transform:translate(3px,1px);opacity:1}94%{opacity:0}}@keyframes gsxG2{0%,84%,100%{transform:none;opacity:0}87%{transform:translate(3px,1px);opacity:1}91%{transform:translate(-3px,0);opacity:1}95%{opacity:0}}'
	. '@media (prefers-reduced-motion:reduce){[data-gsx-text],[data-gsx-text] .gsx-u,[data-gsx-text]::before,[data-gsx-text]::after,.gs-car__track{animation:none!important;transition:none!important}html.gsx-on [data-gsx-text]{visibility:visible!important}}';
}

/** The script (window.gsxInit, window.gsxText; the builder's preview loads it with __gsxNoAuto). */
function gend_society_bix_js() {
	return <<<'JS'
(function(){var D=document;
function kids(el,c){return [].slice.call(el.children).filter(function(x){return x.classList.contains(c);});}
function acc(a){if(a.__gsx)return;a.__gsx=1;var items=kids(a,'gs-acc__item'),open=a.getAttribute('data-gs-acc-open')||'first';
items.forEach(function(it,i){var h=it.querySelector(':scope>.gs-acc__head');if(!h)return;h.setAttribute('role','button');h.tabIndex=0;
var set=function(on){it.classList.toggle('is-open',on);h.setAttribute('aria-expanded',on?'true':'false');};set(open==='all'||(open==='first'&&i===0));
var t=function(){var on=!it.classList.contains('is-open');if(on&&a.getAttribute('data-gs-acc-multi')!=='yes')items.forEach(function(o){if(o!==it){o.classList.remove('is-open');var oh=o.querySelector(':scope>.gs-acc__head');if(oh)oh.setAttribute('aria-expanded','false');}});set(on);};
h.addEventListener('click',t);h.addEventListener('keydown',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();t();}});});a.classList.add('gsx-ready');}
function tabs(t){if(t.__gsx)return;t.__gsx=1;var nav=t.querySelector(':scope>.gs-tabs__nav'),b=nav?[].slice.call(nav.querySelectorAll('.gs-tabs__btn')):[],p=kids(t,'gs-tabs__panel');
var open=t.getAttribute('data-gs-tabs-open')||'1',coll=t.getAttribute('data-gs-tabs-collapse')==='yes'||open==='none',cur=-2;
var show=function(i,user){if(user&&coll&&i===cur)i=-1;cur=i;b.forEach(function(x,j){x.classList.toggle('is-active',j===i);x.setAttribute('role','tab');x.setAttribute('aria-selected',j===i?'true':'false');x.tabIndex=j===i?0:-1;});p.forEach(function(x,j){x.classList.toggle('is-active',j===i);x.setAttribute('role','tabpanel');});};
if(nav)nav.setAttribute('role','tablist');
b.forEach(function(x,i){x.addEventListener('click',function(){show(i,true);});if(t.getAttribute('data-gs-tabs-event')==='hover')x.addEventListener('mouseenter',function(){if(cur!==i)show(i);});
x.addEventListener('keydown',function(e){var k=(e.key==='ArrowRight'||e.key==='ArrowDown')?1:(e.key==='ArrowLeft'||e.key==='ArrowUp')?-1:0;if(k){e.preventDefault();var n=(i+k+b.length)%b.length;show(n);b[n].focus();}});});
show(open==='none'?-1:Math.min(b.length-1,Math.max(0,(parseInt(open,10)||1)-1)));t.classList.add('gsx-ready');}
function car(c){if(c.__gsx)return;var slides=kids(c,'gs-car__slide');if(!slides.length)return;c.__gsx=1;
var A=function(k,d){return c.getAttribute('data-gs-car-'+k)||d;};var vp=D.createElement('div');vp.className='gs-car__viewport';var tr=D.createElement('div');tr.className='gs-car__track';
slides.forEach(function(s){tr.appendChild(s);});vp.appendChild(tr);c.appendChild(vp);
var effect=A('effect','slide'),fade=effect==='fade'||effect==='zoom';c.style.setProperty('--gsx-speed',A('speed','550')+'ms');var hh=A('height','auto');if(hh!=='auto')c.style.setProperty('--gsx-h',/vh$/.test(hh)?hh:hh+'px');
if(fade)c.classList.add('gs-car--fade');if(effect==='zoom')c.classList.add('gs-car--zoom');if(effect==='coverflow')c.classList.add('gs-car--coverflow');
var n=slides.length,idx=0,loop=A('loop','yes')==='yes';
var per=function(){var w=innerWidth;var v=parseFloat(w<768?A('per-m','1'):w<1100?A('per-t','1'):A('per','1'))||1;return fade?1:v;};
var maxI=function(){return fade?n-1:Math.max(0,Math.ceil(n-per()));};
var kind=A('dots','dots'),dots=null,cnt=null,bar=null,timer=null,paused=false;
function go(i,user){var m=maxI();if(i>m)i=loop?0:m;if(i<0)i=loop?m:0;idx=i;
if(!fade){var s=slides[i];tr.style.transform='translateX('+(-s.offsetLeft)+'px)';}
slides.forEach(function(s,j){s.classList.toggle('is-active',j===i);});
if(dots)[].forEach.call(dots.children,function(d,j){d.classList.toggle('is-active',j===i);d.setAttribute('aria-current',j===i?'true':'false');});
if(cnt)cnt.textContent=(i+1)+' / '+(m+1);
if(bar){bar.style.transition='none';bar.style.width='0';void bar.offsetWidth;bar.style.transition='width '+A('int','5000')+'ms linear';bar.style.width='100%';}
if(user)restart();}
function restart(){clearInterval(timer);if(A('auto','yes')==='yes'&&n>1)timer=setInterval(function(){if(!paused&&!D.hidden)go(idx+1);},+A('int','5000'));}
var below=null;
if(A('arrows','yes')==='yes'){var mk=function(d,l){var b=D.createElement('button');b.type='button';b.className='gs-car__arrow gs-car__arrow--'+d;b.setAttribute('aria-label',l);b.innerHTML=d==='prev'?'&#8249;':'&#8250;';b.addEventListener('click',function(){go(idx+(d==='prev'?-1:1),true);});return b;};
var pv=mk('prev','Previous slide'),nx=mk('next','Next slide');if(A('arrowpos','inside')==='below'){below=D.createElement('div');below.className='gs-car__below';below.appendChild(pv);c.appendChild(below);below._nx=nx;}else{c.appendChild(pv);c.appendChild(nx);}}
if(kind==='dots'||kind==='lines'||kind==='thumbs'){dots=D.createElement('div');dots.className='gs-car__dots gs-car__dots--'+kind;
for(var j=0;j<=maxI();j++){(function(j){var d=D.createElement('button');d.type='button';d.setAttribute('aria-label','Slide '+(j+1));
if(kind==='thumbs'){var im=slides[j].querySelector('img');if(im)d.style.backgroundImage='url("'+(im.currentSrc||im.src)+'")';else d.textContent=String(j+1);}
d.addEventListener('click',function(){go(j,true);});dots.appendChild(d);})(j);}(below||c).appendChild(dots);}
else if(kind==='numbers'){cnt=D.createElement('div');cnt.className='gs-car__count';c.appendChild(cnt);}
else if(kind==='progress'){var pb=D.createElement('div');pb.className='gs-car__progress';bar=D.createElement('i');pb.appendChild(bar);c.appendChild(pb);}
if(below&&below._nx)below.appendChild(below._nx);
if(A('pause','yes')==='yes'){c.addEventListener('mouseenter',function(){paused=true;});c.addEventListener('mouseleave',function(){paused=false;});}
if(A('swipe','yes')==='yes'){var x0=null;vp.addEventListener('pointerdown',function(e){x0=e.clientX;});vp.addEventListener('pointerup',function(e){if(x0===null)return;var dx=e.clientX-x0;x0=null;if(Math.abs(dx)>40)go(idx+(dx<0?1:-1),true);});vp.addEventListener('dragstart',function(e){e.preventDefault();});}
c.setAttribute('role','region');c.setAttribute('aria-roledescription','carousel');
var lay=function(){c.style.setProperty('--gsx-per',per());};addEventListener('resize',function(){lay();go(Math.min(idx,maxI()));});
lay();c.classList.add('gsx-ready');requestAnimationFrame(function(){go(0);restart();});}
function plain(el){return !el.children.length;}
function split(el,words){var t=el.textContent;el.setAttribute('aria-label',t);var parts=words?t.split(/(\s+)/):Array.from(t);el.textContent='';var i=0;
parts.forEach(function(p){if(p==='')return;if(/^\s+$/.test(p)){el.appendChild(D.createTextNode(p));return;}var s=D.createElement('span');s.className='gsx-u';s.setAttribute('aria-hidden','true');s.style.setProperty('--i',i++);s.textContent=p;el.appendChild(s);});}
function run(el){var fx=el.getAttribute('data-gsx-text'),sp=el.getAttribute('data-gsx-speed'),k=sp==='slow'?1.6:sp==='fast'?.55:1,loop=el.getAttribute('data-gsx-loop')==='yes';el.style.setProperty('--gsx-k',k);
if(fx==='typewriter'){var full=el.textContent;if(!plain(el)){el.classList.add('gsx-go');return;}el.setAttribute('aria-label',full);el.textContent='';var tx=D.createElement('span'),caret=D.createElement('span');caret.className='gsx-caret';caret.setAttribute('aria-hidden','true');el.appendChild(tx);el.appendChild(caret);el.classList.add('gsx-go');
var i=0,dir=1;(function step(){i+=dir;tx.textContent=full.slice(0,i);if(dir>0&&i>=full.length){if(!loop)return;dir=-1;setTimeout(step,1600*k);return;}if(dir<0&&i<=0)dir=1;setTimeout(step,(dir>0?55:28)*k);})();return;}
if(fx==='words'||fx==='letters'||fx==='wave'){if(plain(el))split(el,fx==='words');el.classList.add('gsx-go');return;}
if(fx==='rotate'){var ws=(el.getAttribute('data-gsx-words')||'').split('|').map(function(s){return s.trim();}).filter(Boolean);if(!ws.length||!plain(el)){el.classList.add('gsx-go');return;}
var tt=el.textContent.replace(/\s+$/,''),m=tt.match(/^([\s\S]*?)(\S+)$/),lead=m?m[1]:'';ws.unshift(m?m[2]:tt);el.textContent=lead;var w=D.createElement('span');w.className='gsx-rot';w.textContent=ws[0];el.appendChild(w);el.classList.add('gsx-go');
var j=0,tick=function(){j++;if(j>=ws.length){if(!loop)return;j=0;}w.classList.add('is-out');setTimeout(function(){w.textContent=ws[j];w.classList.remove('is-out');w.classList.add('is-in');setTimeout(function(){w.classList.remove('is-in');},400*k);},300*k);setTimeout(tick,2200*k);};setTimeout(tick,2200*k);return;}
if(fx==='counter'){var re=/-?\d[\d,]*(\.\d+)?/,src=el.textContent,mm=src.match(re);if(!mm){el.classList.add('gsx-go');return;}var target=parseFloat(mm[0].replace(/,/g,'')),dec=mm[1]?mm[1].length-1:0,t0=null,dur=1800*k;
var fmt=function(v){return v.toLocaleString(undefined,{minimumFractionDigits:dec,maximumFractionDigits:dec});};el.classList.add('gsx-go');
var f=function(ts){if(t0===null)t0=ts;var p=Math.min(1,(ts-t0)/dur),e=1-Math.pow(1-p,3);el.textContent=src.replace(re,fmt(target*e));if(p<1)requestAnimationFrame(f);else if(loop)setTimeout(function(){t0=null;requestAnimationFrame(f);},2500);};requestAnimationFrame(f);return;}
if(fx==='glitch')el.setAttribute('data-gsx-t',el.textContent);el.classList.add('gsx-go');}
function textInit(el,now){if(el.__gsxt&&!now)return;el.__gsxt=1;var d=+(el.getAttribute('data-gsx-delay')||0),start=function(){setTimeout(function(){run(el);},d);};
if(now||el.getAttribute('data-gsx-start')==='load'||!('IntersectionObserver' in window)){start();return;}
var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){io.disconnect();start();}});},{threshold:.25});io.observe(el);}
window.gsxText=function(el,now){el.__gsxt=0;textInit(el,now);};
function init(root){root=root||D;root.querySelectorAll('.gs-acc').forEach(acc);root.querySelectorAll('.gs-tabs').forEach(tabs);root.querySelectorAll('.gs-car').forEach(car);root.querySelectorAll('[data-gsx-text]').forEach(function(el){if(el.getAttribute('data-gsx-text'))textInit(el);});}
window.gsxInit=init;
if(!window.__gsxNoAuto){D.documentElement.classList.add('gsx-on');if(D.readyState!=='loading')init();else D.addEventListener('DOMContentLoaded',function(){init();});}
})();
JS;
}

/**
 * Loads the styles, and the script on the site.
 *
 * @param bool $script With the script.
 */
function gend_society_bix_enqueue( $script ) {
	static $css = false, $js = false;
	if ( ! $css ) {
		$css = true;
		wp_register_style( 'gend-society-bix', false, array(), GEND_SOCIETY_VERSION );
		wp_enqueue_style( 'gend-society-bix' );
		wp_add_inline_style( 'gend-society-bix', gend_society_bix_css() );
	}
	if ( $script && ! $js ) {
		$js = true;
		wp_register_script( 'gend-society-bix', false, array(), GEND_SOCIETY_VERSION, true );
		wp_enqueue_script( 'gend-society-bix' );
		wp_add_inline_script( 'gend-society-bix', gend_society_bix_js() );
	}
}

// Canvas Block Library (2026-12-07): the runtime registry loads these styles and this script only where a block
// uses them (and styles only in the edit canvas). The hooks below stay as the fallback when the registry is absent.
add_filter(
	'gend_society_runtime_modules',
	static function ( $mods ) {
		$mods['bix'] = array(
			'label' => 'Accordion, tabs, carousel, animated text',
			'sniff' => array( 'gs-acc', 'gs-tabs', 'gs-car', 'data-gsx-text="' ),
			'css'   => 'gend_society_bix_css',
			'js'    => 'gend_society_bix_js',
		);
		return $mods;
	}
);

if ( ! function_exists( 'gend_society_runtime_enqueue_for' ) ) :
add_filter(
	'render_block',
	static function ( $html ) {
		if ( ! is_admin() && is_string( $html ) && preg_match( '/\b(gs-acc|gs-tabs|gs-car)\b|data-gsx-text="[a-z]/', $html ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the builder's edit canvas runs no page scripts.
			$canvas = isset( $_REQUEST['gsb_canvas'] ) && ( ! isset( $_REQUEST['gsb_mode'] ) || 'edit' === $_REQUEST['gsb_mode'] );
			gend_society_bix_enqueue( ! $canvas );
		}
		return $html;
	}
);

// The builder canvas (edit and preview): the styles, so the blocks look right while every part stays editable.
add_action(
	'wp_enqueue_scripts',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! empty( $_REQUEST['gsb_canvas'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			gend_society_bix_enqueue( isset( $_REQUEST['gsb_mode'] ) && 'front' === $_REQUEST['gsb_mode'] );
		}
	},
	30
);

endif;

// The builder's "Preview" for animated text runs this script inside the canvas.
add_filter(
	'gend_society_lb_ix_runtime',
	static function () {
		return gend_society_bix_js();
	}
);
