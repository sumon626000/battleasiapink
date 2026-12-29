import{playSpinCredit}from'./spin-live-effects.js';
import{r as e}from"./rolldown-runtime-hePW80VL.js";import{i as t,t as n}from"./react-BXM82Vr3.js";import{r}from"./api-Bf9aQBOU.js";import{Y as i,s as a}from"./index-TJeaGhiq.js";import{s as o}from"./LevelBadge-CgZUab9E.js";import{b as s,x as c}from"./earn-CqjkaULY.js";import"./motion-CPsePXYc.js";var l=e(t(),1),u=n(),d={violet:`#7336df`,"violet-deep":`#5925be`,"violet-soft":`#ccaef7`,lavender:`#e6d6fb`,gold:`#f0bf4b`,pink:`#a42aa7`,emerald:`#207a58`,sky:`#3159a5`,ink:`#251739`},f=new Set([`lavender`,`gold`,`violet-soft`]);function p(e){return d[e]??(/^#[0-9a-f]{6}$/i.test(e)?e:`var(--aa-violet)`)}function m(e){if(f.has(e))return`#211237`;if(/^#[0-9a-f]{6}$/i.test(e)){let t=parseInt(e.slice(1),16);return(.299*(t>>16&255)+.587*(t>>8&255)+.114*(t&255))/255>.62?`#211237`:`var(--aa-on-primary, #fff)`}return`var(--aa-on-primary, #fff)`}var h={smooth:e=>1-(1-e)**3,snappy:e=>1-(1-e)**5,gentle:e=>Math.sin(e*Math.PI/2),bounce:e=>1+2.15*(e-1)**3+1.15*(e-1)**2};function g(){let e=(0,l.useRef)(null),t=(0,l.useRef)(0),n=(0,l.useCallback)(()=>{if(!e.current)try{let t=window.AudioContext||window.webkitAudioContext;t&&(e.current=new t)}catch{e.current=null}},[]),r=(0,l.useCallback)(()=>{let n=e.current,r=performance.now();if(!(!n||r-t.current<38)){t.current=r;try{let e=n.createOscillator(),t=n.createGain();e.type=`square`,e.frequency.value=1500,t.gain.setValueAtTime(.045,n.currentTime),t.gain.exponentialRampToValueAtTime(1e-4,n.currentTime+.03),e.connect(t).connect(n.destination),e.start(),e.stop(n.currentTime+.035)}catch{}}},[]);return(0,l.useEffect)(()=>()=>void e.current?.close().catch(()=>void 0),[]),{unlock:n,tick:r}}function _(e,t,n){let r=Math.PI*2/t,i=e*r-Math.PI/2,a=i+r,o=n*Math.cos(i),s=n*Math.sin(i),c=n*Math.cos(a),l=n*Math.sin(a);return t===1?`M0 ${-n} A${n} ${n} 0 1 1 -0.01 ${-n} Z`:`M0 0 L${o.toFixed(3)} ${s.toFixed(3)} A${n} ${n} 0 ${+(r>Math.PI)} 1 ${c.toFixed(3)} ${l.toFixed(3)} Z`}function v({segments:e}){let t=Math.max(1,e.length),n=360/t;return(0,u.jsxs)(`svg`,{className:t>=12?`spw-face is-dense`:`spw-face`,viewBox:`-100 -100 200 200`,"aria-hidden":!0,children:[(0,u.jsx)(`circle`,{r:`99`,className:`spw-rim`}),e.map((e,r)=>{let i=r*n+n/2-90,a=e.label.length>12?`${e.label.slice(0,11)}…`:e.label;return(0,u.jsxs)(`g`,{children:[(0,u.jsx)(`path`,{d:_(r,t,92),style:{fill:p(e.color)},className:`spw-slice`}),(0,u.jsx)(`g`,{transform:`rotate(${i}) translate(${t>=12?61:56} 0)${i>90&&i<270?` rotate(180)`:``}`,children:(0,u.jsx)(`text`,{className:`spw-label`,style:{fill:m(e.color)},textAnchor:`middle`,dominantBaseline:`middle`,children:a})})]},e.id+":"+r)}),Array.from({length:t}).map((e,t)=>{let r=(t*n-90)*(Math.PI/180);return(0,u.jsx)(`circle`,{className:`spw-pin`,cx:(95*Math.cos(r)).toFixed(2),cy:(95*Math.sin(r)).toFixed(2),r:`2.4`},`pin${t}`)})]})}function y({state:e,onSpun:t,onError:n,size:d=`lg`,autoFocus:f,controlRef:p,onSpinningChange:m}){let{t:_}=i(),y=a(`missions`),b=(0,l.useRef)(null),x=(0,l.useRef)(0),S=(0,l.useRef)(0),C=(0,l.useRef)(null),B=(0,l.useRef)(!1),[w,T]=(0,l.useState)(!1),[E,D]=(0,l.useState)(null),{unlock:O,tick:k}=g(),copies=e.segments.length>1?Math.ceil(12/e.segments.length):1,A=Array.from({length:copies},()=>e.segments).flat(),j=Math.max(1,A.length),M=e.animation;(0,l.useEffect)(()=>()=>{if(typeof S.current==='function')S.current()},[]),(0,l.useEffect)(()=>m?.(w),[w,m]);let N=e=>{x.current=e,b.current&&(b.current.style.transform=`rotate(${e}deg)`)},P=(e,t)=>{let n=360/j,r=(Math.random()-.5)*n*.6,i=x.current-(x.current%360+360)%360+Math.max(2,M.turns)*360+(360-(e+.5)*n)+r;if(!y.motion||document.documentElement.dataset.motion===`off`||window.matchMedia(`(prefers-reduced-motion: reduce)`).matches){N(i),t();return}if(!b.current)return;S.current=rotateWheel(b.current,x.current,i,M,n,k,()=>{x.current=i;S.current=null;t()})},F=async()=>{if(!(B.current||w||!e.enabled||e.queue.count<1)){B.current=!0,M.tickSound&&O(),T(!0),D(null),C.current||(C.current=s(`spin`));try{let e=await c(C.current);C.current=null;let n=A.findIndex(t=>t.id===e.segmentId),r=()=>{D(e),void playSpinCredit(e,b.current).finally(()=>{B.current=!1,T(!1),t(e,n>=0)})};n<0?r():P(n+Math.floor(Math.random()*copies)*(A.length/copies),r)}catch(e){(!r(e)||e.status!==0)&&(C.current=null),B.current=!1,T(!1),n?.(r(e)?e.message:o(_,`spin.fail`,`Spin failed. Try again.`))}}};return(0,l.useEffect)(()=>{if(p)return p.current=()=>void F(),()=>{p.current=null}}),(0,u.jsxs)(`div`,{className:`spw spw--${d}${w?` is-spinning`:``}`,children:[copies>1?u.jsx("small",{className:"spw-odds-note",children:/[ঀ-৿]/.test(_ ("spin.title"))?"একই পুরস্কার একাধিক ঘরে আছে। জেতার সম্ভাবনা অপরিবর্তিত।":"Repeated slots do not change prize odds."}):null,(0,u.jsxs)(`div`,{className:`spw-stage`,children:[(0,u.jsx)(`span`,{className:`spw-pointer`,"aria-hidden":!0}),(0,u.jsx)(`div`,{className:`spw-frame`,children:(0,u.jsx)(`div`,{className:`spw-rotor`,ref:b,children:(0,u.jsx)(v,{segments:A})})}),(0,u.jsx)(`button`,{type:`button`,className:`spw-hub`,onClick:()=>void F(),disabled:w||e.queue.count<1||!e.enabled,autoFocus:f,"aria-label":o(_,`spin.spinNow`,`Spin now`),children:w?`…`:o(_,`spin.go`,`SPIN`)})]}),(0,u.jsx)(`p`,{className:`spw-result`,role:`status`,"aria-live":`polite`,children:E?E.reward.type===`none`?(0,u.jsx)(`span`,{children:o(_,`spin.noLuck`,`No prize this time — better luck next spin!`)}):(0,u.jsxs)(`span`,{children:[o(_,`spin.youWon`,`You won`),` `,(0,u.jsx)(`b`,{children:E.reward.label})]}):w?(0,u.jsx)(`span`,{children:o(_,`spin.spinning`,`Spinning…`)}):null})]})}export{y as t};

// Keep the wheel on one compositor layer. Audio samples progress but never drives rotation.
function rotateWheel(node, start, end, options, slice, tick, finish) {
  const duration = Math.max(800, Number(options.durationMs) || 3600);
  const easing = {
    smooth: 'cubic-bezier(.16,.05,.18,1)',
    gentle: 'cubic-bezier(.25,.08,.35,1)',
    snappy: 'cubic-bezier(.10,.08,.12,1)',
    bounce: 'cubic-bezier(.22,.05,.28,1.06)'
  }[options.easing] || 'cubic-bezier(.16,.05,.18,1)';
  let frame = 0, last = Math.floor(start / slice);
  const angle = value => 'rotate(' + value + 'deg)';
  const stopAtPrize = () => {
    cancelAnimationFrame(frame);
    node.style.transform = angle(end);
    finish();
  };
  function sound(progress) {
    const next = Math.floor((start + (end - start) * progress) / slice);
    if (last !== next) { last = next; tick(); }
  }
  if (typeof node.animate === 'function') {
    const animation = node.animate([{transform:angle(start)}, {transform:angle(end)}],
      {duration, easing, fill:'both'});
    animation.onfinish = () => {
      node.style.transform = angle(end);
      animation.cancel();
      stopAtPrize();
    };
    if (options.tickSound) {
      const sample = () => {
        const progress = animation.effect.getComputedTiming().progress;
        if (progress != null) sound(progress);
        frame = requestAnimationFrame(sample);
      };
      frame = requestAnimationFrame(sample);
    }
    return () => {
      animation.onfinish = null;
      animation.cancel();
      cancelAnimationFrame(frame);
    };
  }
  const since = performance.now();
  const step = now => {
    const time = Math.max(0, Math.min(1, (now - since) / duration));
    const progress = (h[options.easing] || h.smooth)(time);
    node.style.transform = angle(start + (end - start) * progress);
    if (options.tickSound) sound(progress);
    if (time < 1) frame = requestAnimationFrame(step);
    else stopAtPrize();
  };
  frame = requestAnimationFrame(step);
  return () => cancelAnimationFrame(frame);
}
