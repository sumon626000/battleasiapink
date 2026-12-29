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
 const allowed=d?.sandbox&&(d?.agent||d?.application?.status==="sandbox")
 const tabs=[["home",tr("Overview","সারাংশ")],["orders",tr("Orders","অর্ডার")],["chat",tr("Chat","চ্যাট")],["income",tr("Earnings","আয়")],["market",tr("Market","বাজার")]]
 if(tab==="centre")return <main className="aa-page aa-page--wide agent-centre"><div className="agent-line"><a href="/user/shop">← {tr("Back to shop","শপে ফিরুন")}</a></div><h1 className="aa-h1">{tr("Agent Centre","এজেন্ট সেন্টার")}</h1><AgentPanel bn={bn} expanded/></main>
 if(tab==="p2p"){
  const market=d?.markets.find(m=>m.country===d.country)
  return <main className="aa-page aa-page--wide p2p-page">
   <div className="agent-line"><a href="/user/shop">← {tr("Buy BAC","BAC কিনুন")}</a><a href={agentLink("centre")}>{tr("Agent Centre","এজেন্ট সেন্টার")} →</a></div>
   <h1 className="aa-h1">P2P <em>{tr("Marketplace","মার্কেটপ্লেস")}</em></h1>
   {!d&&!error&&<p role="status">{tr("Loading market…","বাজার লোড হচ্ছে…")}</p>}
   {error&&<div role="alert">{error} <Btn onClick={()=>retry(n=>n+1)}>{tr("Retry","আবার চেষ্টা করুন")}</Btn></div>}
   {d&&<>
    {!d.country&&<p className="p2p-guidance">{tr("Set your country in your player profile to see local agents and payment options.","স্থানীয় এজেন্ট ও পেমেন্ট পদ্ধতি দেখতে প্লেয়ার প্রোফাইলে দেশ সেট করুন।")}</p>}
    <section className="p2p-context">{[
     [tr("Account market","অ্যাকাউন্টের দেশ"),market?.name||d.country||tr("Country not set","দেশ সেট হয়নি")],
     ...(market?[[tr("Currency","মুদ্রা"),market.currency],
     [tr("Languages","ভাষা"),market.languages?.split(",").join(", ")||"—"]]:[]),
     [tr("Your time zone","আপনার সময় অঞ্চল"),Intl.DateTimeFormat().resolvedOptions().timeZone]
    ].map(([name,value])=><div key={name}><small>{name}</small><strong>{value}</strong></div>)}</section>
    {d.sandbox?<Marketplace bn={bn}/>:d.manual?<ManualMarket a={d.agent} expanded/>:<div className="p2p-off"><NavGlyph tab="market"/><div><strong>{tr("Trading unavailable","লেনদেন বন্ধ")}</strong><p>{tr("New orders are not available for your account right now.","এই মুহূর্তে আপনার অ্যাকাউন্টে নতুন অর্ডার নেওয়া হচ্ছে না।")}</p></div></div>}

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
 {d&&(tab==="market"&&d.sandbox?<Marketplace bn={bn}/>:allowed&&tabs.some(([t])=>tab===t)?<Desk id={d.application.id} bn={bn} tab={tab}/>:<p>{tr("Agent access unavailable. Check your application in Shop.","শপে আবেদনের অবস্থা দেখুন।")}</p>)}
 </div></div></main>
}
function MarketCard({x,onPick,bn,side,children}){
 const tr=(a,b)=>bn?b:a
 return <article className="ad-card offer-tile">
 <div className="agent-line"><strong className="ad-business"><NavGlyph tab="market"/>{x.business}</strong><span className="ad-pill" data-online={!!Number(x.online)}>{Number(x.online)?tr("● Available","● চালু"):tr("Away","বিরতিতে")}</span></div>
 <details className="offer-profile"><summary>{tr("Agent profile","এজেন্ট প্রোফাইল")} · AG-{x.id}</summary>
 {x.avatar&&<img src={x.avatar} width="54" height="54" loading="lazy" alt="" onError={e=>e.currentTarget.hidden=true}/>}
 <strong>{x.business}</strong><p>{x.public_bio}</p><small>{x.opens===x.closes?tr("All day","সারাদিন"):x.opens+" – "+x.closes} · {x.work_zone}</small>
 <p>{tr("Order limit","অর্ডার সীমা")} · {x.order_cap} BAC</p></details>
 <small>{x.country} · {x.language} · {x.methods||"Trial"}</small>
 <div className="agent-line"><b className="market-stock"><img src="/assets/bac-coin.webp?v=13" alt="" width="20" height="20"/>{Number(x.stock).toLocaleString(bn?"bn-BD":"en-US",{maximumFractionDigits:4})} BAC</b><small>{tr("Daily limit","দৈনিক সীমা")} · {x.daily_limit} BAC</small></div>
 <AgentStars x={x}/>
 {children}<div className="offer-actions">
 {side==="buy"&&<Btn disabled={!x.online||!+x.can_sell||!+x.stock} className="aa-btn aa-btn--primary" onClick={()=>onPick("buy")}>{tr("Buy BAC","BAC কিনুন")}</Btn>}
 {side==="sell"&&<Btn className="aa-btn aa-btn--primary" disabled={!x.online||!+x.can_buy} onClick={()=>onPick("sell")}>{tr("Sell BAC","BAC বিক্রি করুন")}</Btn>}
 </div>
 </article>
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
