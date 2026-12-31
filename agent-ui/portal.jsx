const agentLink=tab=>"/user/shop?agent="+tab
export function AgentPortal({bn}){
 const [d,set]=R.useState(),[error,fail]=R.useState("")
 const tr=(en,bd)=>bn?bd:en
 const tab=new URLSearchParams(location.search).get("agent")
 const [attempt,retry]=R.useState(0)
 R.useEffect(()=>{
  if(tab==="centre")return
  let active=true
  set(undefined);fail("")
  api(false,"").then(value=>{if(active)set(value)}).catch(()=>{
   if(active)fail(bn?"এজেন্টের তথ্য লোড হয়নি।":"Could not load agent information.")
  })
  return ()=>{active=false}
 },[tab,attempt,bn])
 useAgentPresence(tab==="centre"?null:d?.profile)
 const allowed=d?.sandbox&&(d?.agent||d?.application?.status==="sandbox")
 const tabs=[["home",tr("Overview","সারাংশ")],["orders",tr("Orders","অর্ডার")],["chat",tr("Chat","চ্যাট")],["income",tr("Earnings","আয়")],["market",tr("Market","বাজার")]]
 if(tab==="centre")return <main className="aa-page aa-page--wide agent-centre"><div className="agent-line"><a href="/user/shop">← {tr("Back to shop","শপে ফিরুন")}</a></div><h1 className="aa-h1">{tr("Agent Centre","এজেন্ট সেন্টার")}</h1><AgentPanel bn={bn} expanded/></main>
 if(tab==="p2p"){
  const market=d?.markets.find(m=>m.country===(d.country||d.previewCountry))
  return <main className="aa-page aa-page--wide p2p-page">
   <div className="exchange-title"><h1 className="aa-h1">P2P <em>{tr("Marketplace","মার্কেটপ্লেস")}</em></h1><a className="aa-btn aa-btn--outline" href={agentLink("centre")}><MarketIcon name="person"/>{tr("Agent Centre","এজেন্ট সেন্টার")} →</a></div>
   {!d&&!error&&<p role="status">{tr("Loading market…","বাজার লোড হচ্ছে…")}</p>}
   {error&&<div role="alert">{error} <Btn onClick={()=>retry(n=>n+1)}>{tr("Retry","আবার চেষ্টা করুন")}</Btn></div>}
   {d&&<>
    {!d.country&&!d.previewCountry&&<p className="p2p-guidance">{tr("Set your country in your player profile to see local agents and payment options.","স্থানীয় এজেন্ট ও পেমেন্ট পদ্ধতি দেখতে প্লেয়ার প্রোফাইলে দেশ সেট করুন।")}</p>}
    <section className="p2p-context" aria-label="Market details">{[
     [d.previewCountry?"Demo market":tr("Account market","অ্যাকাউন্টের দেশ"),market?.name||d.country||tr("Country not set","দেশ সেট হয়নি")],
     ...(market?[[tr("Currency","মুদ্রা"),market.currency],
     [tr("Languages","ভাষা"),market.languages?.split(",").join(", ")||"—"]]:[]),
     [tr("Your time zone","আপনার সময় অঞ্চল"),Intl.DateTimeFormat().resolvedOptions().timeZone]
    ].map(([name,value],i)=><div key={name} title={name}><MarketIcon name={["globe","coin","chat","clock"][i]}/><small>{name}</small><strong>{value}</strong></div>)}</section>
    {d.sandbox?<Marketplace seller={d.sellerAllowed} bn={bn} market={market}/>:d.manual?<ManualMarket bn={bn} seller={d.sellerAllowed} a={d.agent} expanded/>:<div className="p2p-off"><NavGlyph tab="market"/><div><strong>{tr("Trading unavailable","লেনদেন বন্ধ")}</strong><p>{tr("New orders are not available for your account right now.","এই মুহূর্তে আপনার অ্যাকাউন্টে নতুন অর্ডার নেওয়া হচ্ছে না।")}</p></div></div>}

   </>}
  </main>
 }
 return <main className="aa-page aa-page--wide"><div className="agent-box ad-portal" data-tab={tab}>
 <div className="agent-line"><a href={agentLink("centre")}>← {tr("Agent Centre","এজেন্ট সেন্টার")}</a><span className="ad-pill">Sandbox · {tr("Test BAC only","শুধু টেস্ট BAC")}</span></div>
 <h1 className="aa-h1">{tab==="market"?tr("Agent marketplace","এজেন্ট মার্কেটপ্লেস"):tab==="income"?tr("Agent earnings","এজেন্টের আয়"):tr("Agent dashboard","এজেন্ট ড্যাশবোর্ড")}</h1>
 {error&&<div role="alert" className="agent-retry"><span>{error}</span><Btn onClick={()=>retry(n=>n+1)}>{tr("Try again","আবার চেষ্টা করুন")}</Btn></div>}
 {!d&&!error&&<p role="status">{tr("Loading…","লোড হচ্ছে…")}</p>}
 {allowed&&<nav className="ad-tabs" aria-label={tr("Agent","এজেন্ট")}>{tabs.map(([v,label])=><a key={v} href={agentLink(v)} aria-current={tab===v?"page":undefined}><NavGlyph tab={v}/>{label}</a>)}</nav>}
 <div className="agent-content">
 {allowed&&tab==="home"&&d.profile&&<AgentPerformance x={d.profile} bn={bn} full/>}
 {d&&(tab==="market"&&d.sandbox?<Marketplace seller={d.sellerAllowed} bn={bn}/>:allowed&&tabs.some(([t])=>tab===t)?<Desk id={d.application.id} bn={bn} tab={tab}/>:<p>{tr("Agent access unavailable. Check your application in Shop.","শপে আবেদনের অবস্থা দেখুন।")}</p>)}
 </div></div></main>
}
function MarketIcon({name}){
 if(name==="coin")return <img className="trade-coin" alt="" width="19" height="19" src="/assets/bac-coin.webp?v=13"/>
 const paths={
  filter:"M3 7h4m4 0h10M3 17h10m4 0h4M7 5h4v4H7zM13 15h4v4h-4z",chevron:"M6 9l6 6 6-6",down:"M5 5l14 14M8 19h11V8",up:"M5 19L19 5M8 5h11v11",card:"M2 5h20v14H2zM2 10h20M6 15h3",notice:"M12 3L2 21h20ZM12 10v4M12 17v.2",orders:"M5 3h14v18H5zM9 8h6M9 12h6M9 16h3",person:"M16 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21v-2a8 6 0 0 1 16 0v2",
  globe:"M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0M2 12h20M12 2c-5 5-5 15 0 20 5-5 5-15 0-20",
  chat:"M21 11.5a9 9 0 0 1-13 8L3 21l1.5-5A9 9 0 1 1 21 11.5ZM8 10h8M8 14h5",
  coin:"M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0M8 8h6a2 2 0 0 1 0 4H9h5a2 2 0 0 1 0 4H8M10 6v12",
  clock:"M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0M12 6v6l4 2",
  star:"M12 2l3 6.3 7 1-5 5 1.2 7L12 18l-6.2 3.3L7 14.3l-5-5 7-1Z",
  search:"M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0M15 15l6 6"
 }
 return <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d={paths[name]}/></svg>
}
function MarketCard({x,onPick,bn,side,children,saved,toggle,chat,rank}){
 const tr=(a,b)=>bn?b:a,online=!!+x.online, buy=side==="buy"
 const fmt=n=>Number(n).toLocaleString(bn?"bn-BD":"en-US")
 const title=x.business||"AG-"+x.id
 const initials=title.trim().split(/\s+/).slice(0,2).map(word=>word[0]).join("").toUpperCase()
 return <article className="ad-card offer-tile exchange-offer">
 <div className="merchant-head">
 <span className="merchant-icon">{initials}{x.avatar&&!x.avatar.includes("/mock/")&&<img src={x.avatar} alt="" onError={e=>e.currentTarget.hidden=true}/>}</span>
 <div><strong>{title}</strong><small><span className="offer-presence" data-active={online}>{online?tr("Available","অনলাইন"):tr("Away","বিরতিতে")}</span> · {x.language}</small></div>
 <button type="button" className="save-agent" aria-label={tr("Favorite","পছন্দের")+" "+title} aria-pressed={saved} onClick={toggle}><MarketIcon name="star"/></button>
 </div>
 <div className="merchant-methods">{(x.methods||"Trial").split(/[,;]+/).filter(Boolean).map((m,i)=><span key={i}>{m.trim()}</span>)}</div>
 <div className="merchant-limit"><div><small>{buy?tr("Available BAC","মজুত BAC"):tr("Order limit","অর্ডার সীমা")}</small><strong><img width="20" height="20" src="/assets/bac-coin.webp?v=13" alt="BAC"/>{fmt(buy?x.stock:x.order_cap)}</strong></div>
 <div><small>{tr("Daily limit","দৈনিক সীমা")}</small><strong>{fmt(x.daily_limit)} BAC</strong></div></div>
 <AgentPerformance x={x} bn={bn}/>
 <div className="merchant-row"><details className="merchant-info"><summary><MarketIcon name="chevron"/>{tr("Agent profile","এজেন্ট প্রোফাইল")} <span>{rank>0?"#"+rank+" · ":""}{+x.review_count?"★ "+x.rating+" ("+fmt(x.review_count)+")":!+x.closed_count?tr("New agent","নতুন এজেন্ট"):tr("Unrated","রেটিং নেই")}</span></summary>
 <small>AG-{x.id} · {x.country} · {x.opens===x.closes?tr("All day","সারাদিন"):x.opens+" – "+x.closes} · {x.work_zone} · {workDays(x,bn)}</small>
 {x.public_bio&&<p>{x.public_bio}</p>}
 {buy&&<p>{tr("Order limit","অর্ডার সীমা")} · {fmt(x.order_cap)} BAC</p>}
 <AgentStars x={x} inline bn={bn}/></details>
 {children}</div>
 <div className="merchant-buttons">
 {chat&&<Btn onClick={chat} aria-label={tr("Latest order chat","শেষ অর্ডারের চ্যাট")+" · "+title}><MarketIcon name="chat"/>{tr("Chat","চ্যাট")}</Btn>}
 <Btn disabled={!online||(buy?!+x.can_sell||!+x.stock:!+x.can_buy)} className="aa-btn aa-btn--primary" onClick={()=>onPick(side)}>{!online?tr("Offline","অফলাইন"):buy?tr("Buy BAC","BAC কিনুন"):tr("Sell BAC","BAC বিক্রি করুন")}</Btn>
 </div></article>
}
function Portfolio({data,tab,bn}){
 const tr=(a,b)=>bn?b:a
 const wallet=tab==="income"
 const fmt=n=>Number(n).toLocaleString(bn?"bn-BD":"en-US",{maximumFractionDigits:4})
 const inc=data.income
 return <>
 <div className="ad-hero"><div><small>{data.business} · {data.country}</small>
 <h2>{tr(wallet?"Commission wallet":"Available stock",wallet?"কমিশন ওয়ালেট":"স্টকের পরিমাণ")}</h2>
 <strong>{fmt(wallet?data.commissionPaid/10000:data.stock)} <small>BAC</small></strong>
 <p>{wallet?tr("Approved test credits only","শুধু অনুমোদিত টেস্ট ক্রেডিট"):tr("Daily limit","দৈনিক সীমা")+" · "+fmt(data.dailyLimit)+" BAC"}</p></div>
 <img src="/assets/bac-coin.webp?v=13" width="106" height="106" alt=""/></div>
 <div className={wallet?"agent-metrics wallet-metrics":"agent-metrics"}>{(wallet?[[tr("Earned","মোট আয়"),inc.units/10000],[tr("Requested","অনুরোধ"),data.requested/10000],[tr("Available to request","অনুরোধযোগ্য"),(inc.unpaid-data.requested)/10000]]:[[tr("Reserved BAC","সংরক্ষিত BAC"),data.reserved],[tr("Completed","সম্পন্ন"),inc.total],[tr("Volume · BAC","লেনদেন · BAC"),inc.volume],[tr("Disputes","অভিযোগ"),data.disputes]]).map(([k,v])=><div key={k}>{k}<strong>{fmt(v||0)}{wallet&&<small> BAC</small>}</strong></div>)}</div>
 {wallet&&<small className="income-note">{tr("Open a completed order to request its commission. Admin approval credits your test wallet.","কমিশনের জন্য সম্পন্ন অর্ডার খুলুন। অনুমোদনের পর টেস্ট ওয়ালেটে জমা হবে।")}</small>}
 </>
}
function useAgentRelay(channel,refresh){
 const latest=R.useRef(refresh)
 latest.current=refresh
 const [connected,update]=R.useState(false)
 R.useEffect(()=>{
  if(!channel||!["localhost","127.0.0.1"].includes(location.hostname))return
  let ws,closed=false,retry,timer
  function connect(){
   ws=new WebSocket("ws://127.0.0.1:8146")
   ws.onopen=()=>ws.send(channel)
   ws.onmessage=e=>{
    if(e.data==="ready")update(true)
    if(e.data==="refresh"&&!document.hidden&&!timer)timer=setTimeout(()=>{timer=null;latest.current()},1200)
   }
   ws.onclose=()=>{if(!closed){update(false);retry=setTimeout(connect,12000)}}
  }
  connect()
  return ()=>{closed=true;clearTimeout(timer);clearTimeout(retry);ws.close();update(false)}
 },[channel])
 return connected
}

function NavGlyph({tab}){
 const paths={home:"M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z",orders:"M5 3h14v18l-3-2-4 2-4-2-3 2z M9 8h6 M9 12h4",chat:"M3 20l1-5a9 8 0 1 1 4 4z M9 11h6",income:"M3 3v18h18 M7 15l5-6 3 3 6-7",market:"M4 11v10h16V11 M2 10l3-7h14l3 7q-2 4-5 0-2 4-5 0-2 4-5 0-3 4-5 0 M10 21v-6h4v6"}
 return <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d={paths[tab]}/></svg>
}

function useAgentPresence(p){
 R.useEffect(()=>{
  if(!p?.id||p.trial||!+p.available||+p.holiday||!+p.p2p_enabled)return
  const pulse=()=>{if(!document.hidden)api(false,"/desk",{action:"presence",agent_id:p.id}).catch(()=>{})}
  pulse()
  const timer=setInterval(pulse,60000)
  document.addEventListener("visibilitychange",pulse)
  return ()=>{clearInterval(timer);document.removeEventListener("visibilitychange",pulse)}
 },[p?.id,p?.trial,p?.available,p?.holiday,p?.p2p_enabled])
}
function dayNames(bn){
 return bn?["সোম","মঙ্গল","বুধ","বৃহ","শুক্র","শনি","রবি"]:["Mon","Tue","Wed","Thu","Fri","Sat","Sun"]
}
function workDays(x,bn){
 return x.work_days==="1234567"?(bn?"প্রতিদিন":"Daily"):dayNames(bn).filter((_,i)=>x.work_days?.includes(i+1)).join(", ")
}
function AgentPerformance({x,bn,full=false}){
 const t=(en,bd)=>bn?bd:en
 const sec=x.reply_seconds
 const reply=sec==null?"—":sec<60?sec+t("s"," সেকেন্ড"):Math.round(sec/60)+t(" min"," মিনিট")
 if(!full&&!x.trades&&!x.closed_count)return null
 const stats=[[t("Completed","সম্পন্ন"),x.trades],[t("Completion","সম্পন্নের হার"),x.completion_rate==null?"—":x.completion_rate+"%"],[t("Avg. first reply","গড় প্রথম উত্তর"),reply]]
 return <div className="p2p-performance">
 <strong>{x.tier==="New"?t("New agent","নতুন এজেন্ট"):x.tier} {full&&x.review_count>0&&(" · ★ "+x.rating+" ("+x.review_count+")")}</strong>
 <div>{stats.map(([k,v])=><span key={k}><b>{v}</b>{k}</span>)}</div>
 {full&&<details><summary>{t("How ranking works","র‍্যাঙ্কের নিয়ম")}</summary>
 <p>{t("Completion counts completed and cancelled orders. Reply time averages answered chats on completed orders.","সম্পন্ন ও বাতিল অর্ডার থেকে হার গণনা হয়। সম্পন্ন অর্ডারের উত্তর দেওয়া চ্যাট থেকে গড় সময় হিসাব হয়।")}</p>
 <small>{t("Orders · Reviews · Stars · Completion","অর্ডার · রিভিউ · স্টার · সম্পন্নের হার")}</small>
 {["Bronze · 1", "Silver · 10 · 3 · 4★ · 90%", "Gold · 50 · 10 · 4.5★ · 95%", "Elite · 100 · 20 · 4.8★ · 98%"].map(row=><div key={row}>{row}</div>)}</details>}
 </div>
}
