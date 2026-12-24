import{r as e}from"./rolldown-runtime-hePW80VL.js";import{i as t,t as n}from"./react-BXM82Vr3.js";import{n as r}from"./router-CCmAQPnP.js";import{r as i}from"./api-Bf9aQBOU.js";import{Y as a}from"./index-TJeaGhiq.js";import{t as o}from"./swords-BOXYkNOg.js";import{n as s}from"./HudContext-B9yUYZ4b.js";import{p as c}from"./motion-CPsePXYc.js";import{t as l}from"./safeHref-Bdi8PNwz.js";import{n as u,o as d,r as f,t as p}from"./siteSocials-D01ziJEH.js";import{C as m,f as h,l as g,n as _,o as v,p as y}from"./games-4Oz97run.js";import{z as b}from"./lfg-DhBB-jUj.js";/* empty css            */var x=e(t(),1),S=n();function C(){let{t:e}=a();return(0,S.jsxs)(`section`,{className:`lfg-play-card`,"aria-label":b(e,`lfg.eyebrow`,`Squad Finder`),children:[(0,S.jsx)(`span`,{className:`lfg-play-ic`,"aria-hidden":!0,children:(0,S.jsx)(o,{})}),(0,S.jsxs)(`span`,{className:`lfg-play-copy`,children:[(0,S.jsx)(`strong`,{children:b(e,`lfg.playTitle`,`Need teammates?`)}),(0,S.jsx)(`small`,{children:b(e,`lfg.playText`,`Find a squad by game, role and rank — or build your own.`)})]}),(0,S.jsxs)(`span`,{className:`lfg-play-actions`,children:[(0,S.jsx)(r,{className:`aa-btn aa-btn--outline aa-btn--sm aa-btn--pill`,to:`/user/squads`,children:b(e,`sq.eyebrow`,`Squads`)}),(0,S.jsxs)(r,{className:`aa-btn aa-btn--primary aa-btn--sm aa-btn--pill`,to:`/user/lfg`,children:[b(e,`lfg.find`,`Find teammates`),` →`]})]})]})}function T({text:e}){let t=e.trim(),n=t.lastIndexOf(` `);return n<0?(0,S.jsx)(`em`,{children:t}):(0,S.jsxs)(S.Fragment,{children:[t.slice(0,n),` `,(0,S.jsx)(`em`,{children:t.slice(n+1)})]})}var E=(0,S.jsx)(`svg`,{viewBox:`0 0 24 24`,"aria-hidden":!0,children:(0,S.jsx)(`path`,{fill:`currentColor`,d:`M23.5 6.2a3 3 0 0 0-2.1-2.1C19.5 3.5 12 3.5 12 3.5s-7.5 0-9.4.6A3 3 0 0 0 .5 6.2 31.5 31.5 0 0 0 0 12a31.5 31.5 0 0 0 .5 5.8 3 3 0 0 0 2.1 2.1c1.9.6 9.4.6 9.4.6s7.5 0 9.4-.6a3 3 0 0 0 2.1-2.1A31.5 31.5 0 0 0 24 12a31.5 31.5 0 0 0-.5-5.8ZM9.75 15.5v-7l6.2 3.5-6.2 3.5Z`})});import {i as estimate} from './games-4Oz97run.js';
const el=x.createElement, storageKey='ba.favoriteGames';
async function w(games){
  const entries=await Promise.allSettled(games.map(async game=>{
    const rows=game.comingSoon?[]:await g(game.id);
    const open=rows.filter(y);
    const live=rows.filter(row=>['start','live','ongoing'].includes(String(row.status).toLowerCase()));
    const pool=open.map(row=>Number(row.prizeEstimate??row.prizePool??(row.entryFee>0?estimate(row):0)));
    return [game.id,{open:open.length,live:live.length,fee:Math.min(...open.map(row=>Number(row.entryFee))),
      max:Math.max(0,...pool),pool:pool.reduce((sum,v)=>sum+v,0)}];
  }));
  return Object.fromEntries(entries.map((entry,i)=>entry.status==='fulfilled'?entry.value:[games[i].id,{failed:true}]));
}
function icon(path){
  return el('svg',{viewBox:'0 0 24 24',width:20,height:20,fill:'none',stroke:'currentColor',strokeWidth:2,strokeLinecap:'round',strokeLinejoin:'round','aria-hidden':true},el('path',{d:path}));
}
const pad=icon('M7 6h10c4 0 4 4 5 10q0 6-5 1H7q-5 5-5-1C3 10 3 6 7 6ZM6 12h4m-2-2v4m7-1h.1m2-2h.1');
const trophy=icon('M7 3h10v7a5 5 0 0 1-10 0ZM7 5H3q0 6 4 6m10-6h4q0 6-4 6m-5 4v6m-4 0h8');
const liveIcon=icon('M5 5a10 10 0 0 0 0 14M19 5a10 10 0 0 1 0 14M8 8a6 6 0 0 0 0 8m8-8a6 6 0 0 1 0 8M11 12a1 1 0 1 0 2 0a1 1 0 1 0-2 0');
const heart=icon('M12 21 3 12C-2 5 7 0 12 7c5-7 14-2 9 5Z');
const coin=el('img',{src:'/assets/bac-coin.webp',width:22,height:22,alt:'BAC'});
function stat(label,value,art){
  return el('div',{className:'pa-stat',key:label},el('span',{className:'pa-stat-icon'},art),
    el('b',{className:'pa-stat-val'},value==null?'…':value.toLocaleString()),el('span',{className:'pa-stat-lbl'},label));
}
function readStars(){
  try{const v=JSON.parse(localStorage.getItem(storageKey));if(Array.isArray(v))return v}catch{}
  return [];
}
function Explore({games,info,t,toast,watch,Link=r}){
  const [filter,setFilter]=x.useState(0),[stars,setStars]=x.useState(readStars);
  const bn=/[\u0980-\u09ff]/.test(t('play.title'));
  const txt=(en,bd)=>bn?bd:en;
  const labels=bn?['সব গেম','লাইভ','যোগ দিন','পছন্দের']:['All Games','Live Now','Joinable','Favorites'];
  const partial=games?.some(game=>info[game.id]?.failed);
  const total=k=>games?.length&&!partial&&games.every(game=>info[game.id])?games.reduce((v,game)=>v+info[game.id][k],0):null;
  const list=games?.filter(game=>[true,info[game.id]?.live,info[game.id]?.open,stars.includes(game.id)][filter]);
  function toggle(id){
    const next=stars.includes(id)?stars.filter(v=>v!==id):[...stars,id];
    setStars(next);
    try{localStorage.setItem(storageKey,JSON.stringify(next))}catch{toast(txt('Saved for this visit only','শুধু এবার সেভ হয়েছে'))}
  }
  return el(x.Fragment,null,
    el('header',{className:'pa-head aa-rise'},
      pad,el('h1',{className:'aa-h1 pa-title'},el(T,{text:t('play.title')})),
      el('p',{className:'aa-lead pa-lead'},txt('Pick a game. Find a match. Play.','গেম বাছুন। ম্যাচ খুঁজুন। খেলুন।')),
      el('div',{className:'pa-actions'},el(Link,{className:'pa-quick',to:'/user/account/my-matches'},trophy,txt('My matches','আমার ম্যাচ')),el(Link,{className:'pa-quick',to:'/user/earn'},icon('M12 2 3 14h8l-1 8 11-13h-9Z'),txt('Rewards','পুরস্কার')),el('a',{className:'pa-live-btn',href:watch,target:'_blank',rel:'noopener noreferrer'},E,t('play.watchLive')))),
    el('section',{className:'pa-stats aa-rise-2'},
      stat(txt('Joinable rooms','যোগ দেওয়া যাবে'),partial?'—':total('open'),trophy),stat(txt('Live matches','লাইভ ম্যাচ'),partial?'—':total('live'),liveIcon),
      stat(txt('Est. prizes','সম্ভাব্য পুরস্কার'),partial?'—':total('pool'),coin)),
    games?.length?el('section',{className:'aa-section pa-section aa-rise-3'},
      el('h2',{className:'aa-h2 pa-h2'},el(T,{text:txt('Explore Games','গেম বাছুন')})),
      partial?el('div',{className:'pa-retry',role:'status'},txt('Some room counts are unavailable.','কিছু রুমের তথ্য পাওয়া যায়নি।'),el('button',{type:'button',onClick:()=>location.reload()},t('play.reload'))):null,
      el('div',{className:'pa-filters'},labels.map((label,i)=>el('button',{key:i,type:'button','aria-pressed':filter===i,onClick:()=>setFilter(i)},label))),
      list.length?el('div',{className:'pa-grid'},list.map((game,index)=>{
        const data=info[game.id],fav=stars.includes(game.id),art=_(game);
        return el('div',{key:game.id,className:'pa-tile'},
          el(Link,{className:'pa-card'+(game.comingSoon?' is-soon':''),to:game.comingSoon?'#':'/user/play/'+game.id+(filter===1?'?rooms=live':filter===2?'?rooms=open':''),onClick:event=>{if(game.comingSoon){event.preventDefault();toast(t('play.soon'))}}},
            el('span',{className:'pa-card-art','data-game':h(game)},el('img',{src:art,srcSet:m(art,360,720),sizes:'(max-width:640px) 50vw, 25vw',loading:index<4?'eager':'lazy',alt:'',onError:event=>{
              const img=event.currentTarget;
              if(img.src.endsWith('.png')){img.removeAttribute('srcset');img.src=img.src.replace(/\.png$/,'.svg');return}
              img.style.display='none';img.parentElement.classList.add('is-fallback')
            }}),el('span',{className:'pa-card-mark','aria-hidden':true},game.name.slice(0,2))),
            el('span',{className:'pa-card-veil'}),
            data?.live?el('span',{className:'pa-card-top'},el('span',{className:'aa-badge aa-badge--live'},t('play.liveBadge'))):null,
            el('span',{className:'pa-card-body'},el('strong',{className:'pa-card-title'},game.name),
              el('small',{className:'pa-card-sub','data-open':!!data?.open},game.comingSoon?t('play.soon'):data?.failed?txt('Check rooms','রুম দেখুন'):data?data.open ? data.open+' '+txt(data.open===1?'room to join':'rooms to join','টি রুমে যোগ দিন'):txt('No open rooms','কোনো রুম খোলা নেই'):'…'),
              data?.open>0?el('span',{className:'pa-money'},Number.isFinite(data.fee)?el('span',null,coin,data.fee===0?txt('Free entry','ফ্রি এন্ট্রি'):txt('From ','শুরু ')+data.fee):null,
                data.max>0?el('span',null,trophy,txt('Est. up to ','সম্ভাব্য '),data.max.toLocaleString()):null):null),
            game.comingSoon?null:el('span',{className:'pa-card-go'},icon('M4 12h16m-7-7 7 7-7 7'))),
          el('button',{type:'button',className:'pa-fav','aria-label':labels[3]+' · '+game.name,'aria-pressed':fav,onClick:()=>toggle(game.id)},heart))
      })):el('p',{role:'status'},filter===3?txt('Tap a heart to save a game here.','গেম সেভ করতে হার্ট চাপুন।'):partial?txt('Room data unavailable','রুমের তথ্য পাওয়া যায়নি'):total('open')==null?'…':txt('No matches in this filter right now.','এই ফিল্টারে এখন কোনো ম্যাচ নেই।'))
    ):null)
}
function D(){let{t:e}=a(),{toast:t,register:n}=s(),[o,g]=(0,x.useState)(null),[y,b]=(0,x.useState)({}),[D,O]=(0,x.useState)(``),[k,A]=(0,x.useState)(f(p,`youtube`,`https://youtube.com/@battleasia`));(0,x.useEffect)(()=>n({quickJoin:()=>t(e(`play.pickFirst`)),copyRoom:()=>t(e(`play.roomSoon`)),ready:()=>t(e(`play.joinLobby`)),leave:()=>t(e(`play.notInMatch`)),matchDetails:()=>t(e(`play.openMatch`)),openChat:()=>t(e(`play.joinChat`)),share:async()=>{await navigator.clipboard.writeText(window.location.href),t(e(`play.copied`))},leaderboard:()=>t(e(`play.results`))}),[n,t,e]),(0,x.useEffect)(()=>{let e=f(p,`youtube`,`https://youtube.com/@battleasia`);u().then(t=>{A(f(t,`youtube`,e))})},[]),(0,x.useEffect)(()=>{let t=!0;return v().then(async e=>{if(!t)return;g(e);let n=await w(e);t&&b(n)}).catch(n=>{t&&(g([]),O(i(n)?n.message:e(`play.loadFail`)))}),()=>{t=!1}},[e]);﻿return el("main",{className:"aa-page pa-page"},el(Explore,{games:o,info:y,t:e,toast:t,watch:l(k)||k}),o===null?(0,S.jsx)(`div`,{className:`pa-grid`,"aria-busy":`true`,children:Array.from({length:4}).map((e,t)=>(0,S.jsx)(`div`,{className:`pa-card pa-card--skel aa-skel`},t))}):o.length===0?(0,S.jsxs)(`div`,{className:`aa-empty pa-empty`,children:[(0,S.jsx)(`span`,{className:`aa-empty-art`,"aria-hidden":!0,children:(0,S.jsxs)(`svg`,{viewBox:`0 0 24 24`,fill:`none`,stroke:`currentColor`,strokeWidth:`1.8`,strokeLinecap:`round`,children:[(0,S.jsx)(`path`,{d:`M7 7h10a4 4 0 0 1 4 4v2a4 4 0 0 1-4 4h-1l-2-2h-4l-2 2H7a4 4 0 0 1-4-4v-2a4 4 0 0 1 4-4Z`}),(0,S.jsx)(`path`,{d:`M9 11v4M7 13h4M16 12h.01M18 14h.01`})]})}),(0,S.jsx)(`h2`,{className:`aa-empty-title`,children:D||e(`play.empty`)}),(0,S.jsx)(`p`,{className:`aa-empty-text`,children:e(`play.quietLead`)}),(0,S.jsx)(`button`,{className:`aa-btn aa-btn--primary aa-btn--pill`,type:`button`,onClick:()=>window.location.reload(),children:e(`play.reload`)})]}):null,el(C))}
export {D as PlayPage};