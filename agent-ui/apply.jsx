function Marketplace({bn,market,seller}){
 const [filters,showFilters]=R.useState(false), [active,setActive]=R.useState(0)
 const choices=R.useRef({language:new Set(),methods:new Set()})
 const [side,setSide]=R.useState("buy"),[amount,amountSet]=R.useState(""),[note,notify]=R.useState("")
 const search=R.useRef(),favorites=R.useRef(),last=R.useRef(null)
 async function pref(x,flag){
  const reason=flag==="report"?window.prompt(tr("Report to admin · Describe the issue without private information","সমস্যা লিখুন, ব্যক্তিগত তথ্য দেবেন না"))?.trim():undefined
  if(flag==="report"&&!reason)return
  try{
   await api(false,"/desk",{action:"preference",agent_id:x.id,flag,value:!Number(data.prefs[x.id]?.[flag]),reason})
   notify(flag==="report"?tr("Report recorded","রিপোর্ট জমা হয়েছে"):"")
   load(data.agents.current_page,ref.current.value)
  }catch(e){fail(e.message)}
 }
 const [data,set]=R.useState(null),[id,choose]=R.useState(0),[error,fail]=R.useState("")
 const tr=(en,bd)=>bn?bd:en
 const [loading,pending]=R.useState(true)
 const request=R.useRef(0)
 async function load(page=1,lang=""){
  const seq=++request.current
  const params=new URLSearchParams({page,side,preferred:bn?"bn":"en",favorites:Number(favorites.current.checked),search:search.current.value,language:lang.trim(),amount:minimum.current.value,method:method.current.value.trim(),online:Number(online.current.checked)})
  amountSet(minimum.current.value);pending(true);fail("")
  try{
   const result=await api(false,"/desk?"+params)
   if(seq===request.current){
    for(const key of ["language","methods"]){
     const values=result.agents.data.map(a=>a[key])
     if(key==="language")values.push(market?.languages)
     values.forEach(v=>v?.split(/[,;]+/).map(m=>m.trim()).filter(Boolean).forEach(m=>choices.current[key].add(m)))
    }
    setActive(["favorites","search","language","amount","method","online"].filter(k=>!["","0"].includes(params.get(k))).length)
    set(result)
   }
  }catch(e){if(seq===request.current){fail(e.message);set(null)}}
  finally{if(seq===request.current)pending(false)}
 }
 const minimum=R.useRef(),ref=R.useRef(),method=R.useRef(),online=R.useRef()
 R.useEffect(()=>{load(1,ref.current.value)},[side])
 R.useEffect(()=>{
  if(!data||id||!Object.values(data.prefs).some(p=>+p.watch&&!+p.blocked))return
  const timer=setInterval(async()=>{
   if(document.hidden)return
   try{
    const res=await api(false,"/desk?online=1&watching=1")
    const names=res.agents.data.filter(x=>+res.prefs[x.id]?.watch&&!+res.prefs[x.id]?.blocked).map(x=>x.business)
    if(names.length)notify(tr("Online now","এখন অনলাইন")+" · "+names.join(", "))
   }catch{}
  },30000)
  return ()=>clearInterval(timer)
 },[data,id])
 return <div className={id?"agent-box ad-portal p2p-order":"agent-box ad-portal p2p-browse"}>
 {id>0&&<><Btn onClick={()=>choose(0)}>← {tr("All agents","সব এজেন্ট")}</Btn><Desk customer initialOrder={last.current?.order||0} initialAmount={last.current?.amount||amount} quote={data} initialSide={last.current?.side||side} id={id} key={id} bn={bn} refresh={()=>load(data.agents.current_page,ref.current.value)}/></>}
 <div className="ad-stack" hidden={!!id} style={id?{display:"none"}:{}}>
 {seller&&<PayoutAccounts bn={bn}/>}
 <section className="exchange-filters"><div className="trade-bar"><div className="c-tabs"><Btn aria-pressed={side==="buy"} onClick={()=>setSide("buy")}><MarketIcon name="down"/>{tr("Buy BAC","BAC কিনুন")}</Btn>{seller&&<Btn aria-pressed={side==="sell"} onClick={()=>setSide("sell")}><MarketIcon name="up"/>{tr("Sell BAC","BAC বিক্রি করুন")}</Btn>}</div>
 <span className="trade-rate">{data?.rate>0?"1 "+data.currency+" = "+Number(data.rate)+" BAC":loading?"…":tr("Rate unavailable","রেট নেই")}</span>
 {data&&<OrderInbox bn={bn} onPick={x=>{last.current={order:+x.id};choose(+x.agent_id)}}/>}</div>
 <small className="exchange-warning"><MarketIcon name="notice"/>{tr("Sandbox · Test BAC only. Do not transfer money.","শুধু টেস্ট BAC। টাকা পাঠাবেন না।")}</small>
 {note&&<p role="status">{note}</p>}
 <button type="button" className="trade-filter-toggle" aria-expanded={filters} aria-controls="market-query" onClick={()=>showFilters(!filters)}><MarketIcon name="filter"/>{tr("Filters","ফিল্টার")}{active>0?" · "+active:""}<MarketIcon name="chevron"/></button>
 <form id="market-query" data-open={filters} className="ad-filters market-search c-search" onSubmit={e=>{e.preventDefault();load(1,ref.current.value)}}>
  <label>{tr("Agent","এজেন্ট")}<span className="trade-field"><MarketIcon name="search"/><input ref={search} className="aa-input" placeholder="Search" maxLength="60"/></span></label>
  <label>{tr("Language","ভাষা")}<span className="trade-field"><MarketIcon name="globe"/><input list="trade-language" ref={ref} className="aa-input" placeholder={tr("Any","সব")}/></span></label>
  <label>{tr("Payment method","পেমেন্ট মাধ্যম")}<span className="trade-field"><MarketIcon name="card"/><input list="trade-methods" ref={method} placeholder={tr("Any method","সব মাধ্যম")} className="aa-input" maxLength="50"/></span></label>
  <label>{tr("Amount · BAC","পরিমাণ · BAC")}<span className="trade-field"><MarketIcon name="coin"/><input type="number" inputMode="numeric" min="1" max="400000" className="aa-input" ref={minimum} placeholder="BAC"/></span></label>
  <label><input ref={favorites} type="checkbox" role="switch"/>{tr("Favorites","পছন্দের")}</label>
  <label><input ref={online} type="checkbox" role="switch"/>{tr("Available only","শুধু চালু")}</label>
  <div className="market-actions"><button className="aa-btn aa-btn--primary" type="submit" disabled={loading}>{tr("Find agents","খুঁজুন")}</button>
  <Btn onClick={e=>{e.currentTarget.form.reset();load()}}>{tr("Clear","মুছুন")}</Btn></div>
 </form>{["language","methods"].map(k=><datalist key={k} id={"trade-"+k}>{Array.from(choices.current[k]).sort().map(v=><option value={v} key={v}/>)}</datalist>)}</section>
 {loading&&<p role="status">{tr("Finding agents…","এজেন্ট খোঁজা হচ্ছে…")}</p>}
 {error&&<p role="alert">{error}</p>}
 {!loading&&data&&<><div className="market-summary" aria-live="polite"><strong>{tr("Agents","এজেন্ট")} · {data.agents.total}</strong><span className="market-stock">{tr("Test balance","টেস্ট ব্যালেন্স")} <img src="/assets/bac-coin.webp?v=13" width="20" height="20" alt="BAC"/>{Number(data.balance).toLocaleString(bn?"bn-BD":"en-US",{maximumFractionDigits:4})}</span></div>
 {!data.agents.total&&<div className="ad-notice market-empty" role="status"><NavGlyph tab="market"/><strong>{tr("No matching agents in your region","আপনার অঞ্চলে কোনো এজেন্ট মেলেনি")}</strong><span>{tr("Clear filters or check again later.","ফিল্টার মুছুন অথবা পরে আবার দেখুন।")}</span></div>}
 {data.leaders?.length>0&&<AgentRanks cards={data.leaders} prefs={data.prefs}/>}
 <div className="ad-cards">{data.agents.data.map(x=>{
  const p=data.prefs[x.id]||{},repeat=data.recent[x.id]
  if(+p.blocked)return <article className="ad-card" key={x.id}>{x.business} <Btn onClick={()=>pref(x,"blocked")}>{tr("Unblock","আনব্লক")}</Btn></article>
  const latest=data.previous?.find(o=>+o.agent_id===+x.id)?.latest
  return <MarketCard saved={!!+p.favorite} toggle={()=>pref(x,"favorite")} rank={(data.leaders||[]).findIndex(a=>+a.id===+x.id)+1} chat={latest?()=>{last.current={order:+latest};choose(x.id)}:null} key={x.id} x={x} bn={bn} side={side} onPick={()=>{last.current=null;choose(x.id)}}>
   <div className="c-tools">
    <details className="offer-more"><summary aria-label={tr("More options","আরও অপশন")}>•••</summary>
    {(!x.online||!!+p.watch)&&<Btn aria-pressed={!!+p.watch} onClick={()=>pref(x,"watch")}>{tr("Online alert","অনলাইন নোটিশ")}</Btn>}
    {repeat&&x.online&&repeat.side===side&&<Btn onClick={()=>{last.current=repeat;choose(x.id)}}>{tr("Repeat","আবার")} · {repeat.amount}</Btn>}
<Btn onClick={()=>pref(x,"blocked")}>{tr("Block","ব্লক")}</Btn><Btn onClick={()=>pref(x,"report")}>{tr("Report","রিপোর্ট")}</Btn></details>
   </div>
   {amount&&data.rate>0&&<strong>≈ {(+amount/data.rate).toFixed(2)} {data.currency}</strong>}
  </MarketCard>
 })}</div>
 <Pager list={data.agents} change={p=>{choose(0);load(p,ref.current.value)}}/></>}
 </div></div>
}
// Dial prefixes from M16/data/countries.php. A phone region is independent of market eligibility.
const phoneCodes={"AD":"+376","AE":"+971","AF":"+93","AG":"+1268","AI":"+1264","AL":"+355","AM":"+374","AO":"+244","AQ":"+672","AR":"+54","AS":"+1684","AT":"+43","AU":"+61","AW":"+297","AX":"+358","AZ":"+994","BA":"+387","BB":"+1246","BD":"+880","BE":"+32","BF":"+226","BG":"+359","BH":"+973","BI":"+257","BJ":"+229","BL":"+590","BM":"+1441","BN":"+673","BO":"+591","BR":"+55","BS":"+1242","BT":"+975","BV":"+47","BW":"+267","BY":"+375","BZ":"+501","CA":"+1","CC":"+61","CD":"+243","CF":"+236","CG":"+242","CH":"+41","CI":"+225","CK":"+682","CL":"+56","CM":"+237","CN":"+86","CO":"+57","CR":"+506","CU":"+53","CV":"+238","CW":"+599","CX":"+61","CY":"+357","CZ":"+420","DE":"+49","DJ":"+253","DK":"+45","DM":"+1767","DO":"+1809","DZ":"+213","EC":"+593","EE":"+372","EG":"+20","EH":"+212","ER":"+291","ES":"+34","ET":"+251","FI":"+358","FJ":"+679","FK":"+500","FM":"+691","FO":"+298","FR":"+33","GA":"+241","GB":"+44","GD":"+1473","GE":"+995","GF":"+594","GG":"+44","GH":"+233","GI":"+350","GL":"+299","GM":"+220","GN":"+224","GP":"+590","GQ":"+240","GR":"+30","GS":"+500","GT":"+502","GU":"+1671","GW":"+245","GY":"+592","HK":"+852","HM":"+672","HN":"+504","HR":"+385","HT":"+509","HU":"+36","ID":"+62","IE":"+353","IL":"+972","IM":"+44","IN":"+91","IO":"+246","IQ":"+964","IR":"+98","IS":"+354","IT":"+39","JE":"+44","JM":"+1876","JO":"+962","JP":"+81","KE":"+254","KG":"+996","KH":"+855","KI":"+686","KM":"+269","KN":"+1869","KP":"+850","KR":"+82","KW":"+965","KY":"+1345","KZ":"+7","LA":"+856","LB":"+961","LC":"+1758","LI":"+423","LK":"+94","LR":"+231","LS":"+266","LT":"+370","LU":"+352","LV":"+371","LY":"+218","MA":"+212","MC":"+377","MD":"+373","ME":"+382","MF":"+590","MG":"+261","MH":"+692","MK":"+389","ML":"+223","MM":"+95","MN":"+976","MO":"+853","MP":"+1670","MQ":"+596","MR":"+222","MS":"+1664","MT":"+356","MU":"+230","MV":"+960","MW":"+265","MX":"+52","MY":"+60","MZ":"+258","NA":"+264","NC":"+687","NE":"+227","NF":"+672","NG":"+234","NI":"+505","NL":"+31","NO":"+47","NP":"+977","NR":"+674","NU":"+683","NZ":"+64","OM":"+968","PA":"+507","PE":"+51","PF":"+689","PG":"+675","PH":"+63","PK":"+92","PL":"+48","PM":"+508","PN":"+870","PR":"+1","PS":"+970","PT":"+351","PW":"+680","PY":"+595","QA":"+974","RE":"+262","RO":"+40","RS":"+381","RU":"+7","RW":"+250","SA":"+966","SB":"+677","SC":"+248","SD":"+249","SE":"+46","SG":"+65","SH":"+290","SI":"+386","SJ":"+47","SK":"+421","SL":"+232","SM":"+378","SN":"+221","SO":"+252","SR":"+597","SS":"+211","ST":"+239","SV":"+503","SX":"+1721","SY":"+963","SZ":"+268","TC":"+1649","TD":"+235","TF":"+262","TG":"+228","TH":"+66","TJ":"+992","TK":"+690","TL":"+670","TM":"+993","TN":"+216","TO":"+676","TR":"+90","TT":"+1868","TV":"+688","TW":"+886","TZ":"+255","UA":"+380","UG":"+256","US":"+1","UY":"+598","UZ":"+998","VA":"+379","VC":"+1784","VE":"+58","VG":"+1284","VI":"+1340","VN":"+84","VU":"+678","WF":"+681","WS":"+685","XK":"+383","YE":"+967","YT":"+262","ZA":"+27","ZM":"+260","ZW":"+263"}
function AgentPhone({market,tr,bn}){
 const [choice,choose]=R.useState("")
 const region=choice|| (phoneCodes[market]?market:"")
 const names=R.useMemo(()=>new Intl.DisplayNames([bn?"bn":"en"],{type:"region"}),[bn])
 return <div className="agent-phone">
 <label>{tr("Calling code","দেশের কোড")}
 <select className="aa-input" name="phoneRegion" value={region} onChange={e=>choose(e.target.value)}>
 <option value="">{tr("Code","কোড")}</option>
 {Object.entries(phoneCodes).map(([iso,code])=><option key={iso} value={iso}>{iso} {code} · {names.of(iso)}</option>)}
 </select></label>
 <label>WhatsApp<input className="aa-input" name="whatsapp" type="tel" dir="ltr" autoComplete="tel" maxLength={32} placeholder={region?tr("Phone number","ফোন নম্বর"):tr("+Country code and number","+কোড ও নম্বর")} onInput={e=>e.target.setCustomValidity("")}/></label>
 </div>
}
const marketHints={
 BD:["+880","bKash","Nagad","Bank transfer"],IN:["+91","UPI","Bank transfer"],
 PK:["+92","JazzCash","Easypaisa","Bank transfer"],ID:["+62","DANA","GoPay","Bank transfer"],
 PH:["+63","GCash","Maya","Bank transfer"]
}
function MarketPicker({markets,value,onPick,tr}){
 const [filter,search]=R.useState("")
 const matches=markets.filter(m=>[m.country,m.name,m.currency].join(" ").toLowerCase().includes(filter.trim().toLowerCase()))
 return <div className="apply-market">
 {markets.length>3&&<label>{tr("Find market","দেশ খুঁজুন")}<input type="search" className="aa-input" placeholder={tr("Country or currency","দেশ বা মুদ্রা")} value={filter} onChange={e=>search(e.target.value)}/></label>}

 <label>{tr("Country","দেশ")}<select className="aa-input" name="country" required value={value} onChange={e=>{onPick(e.target.value);search("")}}>
 <option value="">{tr("Select market","দেশ বাছুন")}</option>
 {markets.filter(m=>matches.includes(m)||m.country===value).map(m=><option key={m.country} value={m.country}>{Array.from(m.country.toUpperCase(),c=>String.fromCodePoint(127397+c.charCodeAt(0))).join("")} {m.name} · {m.currency}</option>)}
 </select></label>
 {!matches.length&&filter&&<small role="status">{tr("No matching market","দেশ পাওয়া যায়নি")}</small>}
 </div>
}
export function AgentPanel({bn,expanded=false}){
 const [country,pick]=R.useState("")
 const [d,set]=R.useState(null),[busy,lock]=R.useState(false),[error,fail]=R.useState(""),[open,toggle]=R.useState(expanded)
 const tr=(en,bd)=>bn?bd:en
 async function load(body){
  lock(true);fail("")
  try{if(body)await api(false,"/apply",body);set(await api(false,""))}catch(e){fail(e.message||"Please retry")}finally{lock(false)}
 }
 R.useEffect(()=>{load()},[])
 useAgentPresence(expanded?d?.profile:null)
 const a=d?.application
 const market=country||d?.country||""
 const methods=(marketHints[market]||[]).slice(1)
 const stage=({pending:1,review:1,contacted:1,verification:2,approved:3})[a?.status]??0
 const choices=d?.applicationCountries?Object.entries(d.applicationCountries).map(([country,[name]])=>d.markets.find(m=>m.country===country)||{country,name,currency:tr("Application only","শুধু আবেদন")}):d?.markets||[]
 const closed=!!d&&(!choices.length||!!d.country&&!choices.some(m=>m.country===d.country))
 const input=(name,en,bd,props={})=><label>{tr(en,bd)}<input className="aa-input" required name={name} {...props}/></label>
 return <>
 {expanded&&d?.profile&&<AgentHours p={d.profile} bn={bn} reload={()=>load()}/>}
 {d?.manual&&<ManualMarket bn={bn} seller={d.sellerAllowed} a={d.agent}/>}
 {d&&!d.manual&&!d.sandbox&&expanded&&<div className="trade-off"><NavGlyph tab="market"/><div><strong>{tr("Trade with agents","এজেন্টের সঙ্গে কেনাবেচা")}</strong><small>{tr("BAC trading is unavailable right now.","এখন BAC কেনাবেচা বন্ধ।")}</small></div></div>}
 {d?.sandbox&&<div className="agent-box ad-launch">{(d.agent||a?.status==="sandbox")&&<a href={agentLink("home")}><NavGlyph tab="home"/>{tr("Dashboard","ড্যাশবোর্ড")} →</a>}<a href={agentLink("market")}><NavGlyph tab="market"/>{tr("P2P market","P2P বাজার")} →</a></div>}
 <details className="agent-box" open={open} onToggle={e=>{if(e.target===e.currentTarget)toggle(e.currentTarget.open)}}>
 <summary>{expanded&&a?tr("Application & verification","আবেদন ও যাচাই"):a?tr("Agent centre","এজেন্ট সেন্টার"):tr("Become a BAC agent","BAC এজেন্ট হোন")}<span>{a?.status||tr("Apply now","আবেদন করুন")}</span></summary>
 <div className="agent-content">
 {error&&<p role="alert">{error}</p>}
 {expanded&&d&&(!a||["pending","review","contacted","verification","approved","rejected"].includes(a.status))&&<>
 {!a&&<div className="apply-benefits">{[["income",tr("Commission","কমিশন")],["home",tr("Earnings dashboard","আয়ের হিসাব")],["chat",tr("Order chat","অর্ডার চ্যাট")]].map(([k,title])=><span key={k}><NavGlyph tab={k}/>{title}</span>)}</div>}
 <ol className="apply-progress">{[tr("Apply","আবেদন"),tr("Review","পর্যালোচনা"),tr("Verify","যাচাই"),tr("Approved","অনুমোদন")].map((label,i)=><li key={i} aria-current={stage===i?"step":undefined} data-done={i<stage}><b>{i<stage?"✓":i+1}</b>{label}</li>)}</ol>
 </>}
 {a&&<div className="application-state">{a.status==="sandbox"?tr("Test access only. Identity documents are not needed in sandbox.","শুধু টেস্ট অ্যাক্সেস। স্যান্ডবক্সে পরিচয়পত্র প্রয়োজন নেই।"):a.status==="pending"?tr("Application received. Check messages for updates.","আবেদন জমা হয়েছে। বার্তায় আপডেট দেখুন।"):null}</div>}
 {d&&(!a||a.status==="rejected")&&<form className="ad-form agent-application" onChange={e=>e.currentTarget.elements.whatsapp.setCustomValidity("")} onSubmit={e=>{
 e.preventDefault()
 if(closed||busy)return
 const values=fields(e.currentTarget)
 for(const key of Object.keys(values))values[key]=values[key].trim()
 const prefix=phoneCodes[values.phoneRegion]||""
 delete values.phoneRegion
 if(values.whatsapp){
  const digits=values.whatsapp.replace(/[ ()-]/g,"").replace(/^00/,"+")
  values.whatsapp=digits.startsWith("+")?digits:prefix+digits
  if(!/^\+[1-9][0-9]{7,14}$/.test(values.whatsapp)){
   const phone=e.currentTarget.elements.whatsapp
   phone.setCustomValidity(tr("Select a calling code or enter a full international number (8–15 digits).","দেশের কোড বাছুন বা আন্তর্জাতিক নম্বর দিন (৮–১৫ সংখ্যা)।"))
   phone.reportValidity()
   return
  }
 }
 if(!values.whatsapp&&!values.telegram){
  fail(tr("Add WhatsApp or Telegram.","WhatsApp অথবা Telegram দিন।"))
  e.currentTarget.elements.whatsapp.focus()
  return
 }
 load(values)
 }}>
 <strong className="apply-heading">{tr("Applicant details","আবেদনকারীর তথ্য")}</strong>


 <MarketPicker markets={choices.filter(m=>!d.country||m.country===d.country)} value={market} onPick={pick} tr={tr}/>
 {market&&!closed&&!d.markets.some(m=>m.country===market)&&<p role="status">{tr("Applications only. Trading requires market activation and approval.","শুধু আবেদন নেওয়া হচ্ছে। লেনদেনের জন্য বাজার চালু ও অনুমোদন প্রয়োজন।")}</p>}
 {closed&&<p role="status">{tr("Applications are closed for this market.","এই দেশে আবেদন বন্ধ রয়েছে।")}</p>}
 {input("name","Full name","পূর্ণ নাম",{minLength:2,maxLength:80,autoComplete:"name",placeholder:tr("Your full name","আপনার পুরো নাম")})}
 {input("city","City","শহর",{maxLength:70,placeholder:tr("Your city","আপনার শহর")})}
 {input("language","Preferred language","ভাষা",{maxLength:40,list:"ad-languages",placeholder:tr("Choose or type a language","ভাষা বাছুন বা লিখুন")})}
 <datalist id="ad-languages">{d.markets.find(m=>m.country===(country||d.country))?.languages?.split(",").map(l=><option key={l}>{l}</option>)}</datalist>
 <strong className="apply-heading">{tr("Business details","ব্যবসার তথ্য")}</strong>
 {input("business","Business (optional)","প্রতিষ্ঠান (ঐচ্ছিক)",{required:false,minLength:3,maxLength:100})}
 {input("methods","Payment methods only","পেমেন্ট পদ্ধতির নাম",{maxLength:150,list:"apply-methods",placeholder:tr("Names only, no numbers","শুধু পদ্ধতির নাম")})}
 <datalist id="apply-methods">{methods.map(m=><option key={m}>{m}</option>)}</datalist>
 {input("volume","Expected BAC / month","মাসিক BAC",{type:"number",min:1,max:100000000,placeholder:"1 – 100,000,000"})}
 <label className="apply-story">{tr("Experience (optional)","অভিজ্ঞতা (ঐচ্ছিক)")}<textarea className="aa-input" name="experience" rows={3} maxLength={500} placeholder={tr("Tell us about your experience with players or payments.","প্লেয়ার বা পেমেন্ট নিয়ে আপনার অভিজ্ঞতা লিখুন।")}/></label>
 <strong className="apply-heading">{tr("Contact information","যোগাযোগ")}</strong>
 <p>{tr("Choose a code and enter your WhatsApp number, or paste the full number starting with +. You can also use Telegram only.","কোড বেছে WhatsApp নম্বর দিন অথবা + সহ পুরো নম্বর লিখুন। শুধু Telegram দিলেও হবে।")}</p>
 <AgentPhone market={market} tr={tr} bn={bn}/>
 {input("telegram","Telegram","Telegram",{required:false,pattern:"@?[a-zA-Z0-9_]{5,32}",placeholder:"@username",maxLength:33})}


 <label><input type="checkbox" required name="consent" value="1"/>{tr("I agree to admin contact. Do not send ID documents or passwords.","অ্যাডমিনের যোগাযোগে সম্মত। পরিচয়পত্র বা পাসওয়ার্ড পাঠাবেন না।")}</label>
 <button type="submit" className="aa-btn aa-btn--primary" disabled={busy||closed}>{busy?tr("Submitting…","পাঠানো হচ্ছে…"):tr("Submit application →","আবেদন পাঠান →")}</button></form>}
 {(a||error)&&<div className="agent-line"><Btn disabled={busy} onClick={()=>load()}>{tr("Refresh status","অবস্থা দেখুন")}</Btn>{expanded&&a&&<a className="thread-jump" href="#application-chat">{tr("Messages","বার্তা")} ↓</a>}</div>}
 {open&&a&&<Desk id={a.id} bn={bn} tab="account" applicationStatus={a.status}/>}
 </div></details>
 {d?.agent&&<Sales bn={bn}/>}

 </>
}

function AgentHours({p,bn,reload}){
 const [busy,lock]=R.useState(false),[msg,note]=R.useState("")
 const tr=(a,b)=>bn?b:a
 async function save(e){
  e.preventDefault()
  const data=fields(e.currentTarget)
  data.work_days=new FormData(e.currentTarget).getAll("work_days").join("")
  if(!data.work_days)return note(tr("Select a working day","কাজের দিন বাছুন"))
  lock(true);note("")
  try{
   await api(false,"/desk",{...data,available:!!data.available,holiday:!!data.holiday,action:"availability",agent_id:p.id,version:p.version})
   note(tr("Saved","সেভ হয়েছে"));await reload()
  }catch(err){note(err.message)}finally{lock(false)}
 }
 return <details className="agent-box p2p-hours"><summary>{tr("Profile & availability","প্রোফাইল ও সময়সূচি")} · AG-{p.id}</summary>
 <div className="agent-content"><strong>{p.business}</strong>
 <AgentPerformance x={p} bn={bn} full/>
 <div className="agent-metrics">{[[tr("Order cap","অর্ডার সীমা"),p.order_cap],[tr("Daily limit","দৈনিক সীমা"),p.daily_limit],[tr("Deposit verified / required","জামানত যাচাই / প্রয়োজন"),p.deposit_verified+" / "+p.deposit_required],...(p.stock==null?[]:[[p.trial?tr("Test stock","টেস্ট স্টক"):tr("Wallet balance","ওয়ালেট ব্যালেন্স"),p.stock]])].map(([k,v])=><div key={k}>{k}<strong>{v} BAC</strong></div>)}</div>
 <p>{+p.p2p_enabled?tr("P2P permission granted","P2P অনুমতি রয়েছে"):tr("P2P permission is off. Only an admin can enable it.","P2P অনুমতি বন্ধ। শুধু অ্যাডমিন চালু করতে পারবেন।")}</p>
 <form key={p.version} onSubmit={save}>
 <label>{tr("Public bio","পরিচিতি")}<textarea className="aa-input" name="public_bio" maxLength={180} defaultValue={p.public_bio||""}/></label>
 <fieldset className="p2p-days"><legend>{tr("Working days","কাজের দিন")}</legend>{dayNames(bn).map((day,i)=><label key={day}><input type="checkbox" name="work_days" value={i+1} defaultChecked={(p.work_days||"1234567").includes(i+1)}/>{day}</label>)}</fieldset>
 {!p.trial&&<small>{tr("Keep Agent Centre visible to receive orders. After 3 minutes without a connection you appear away.","অর্ডার পেতে এজেন্ট সেন্টার সামনে রাখুন। ৩ মিনিট সংযোগ না থাকলে অফলাইন দেখাবে।")}</small>}
 <label>{tr("Working time zone","কাজের সময় অঞ্চল")}<select className="aa-input" name="work_zone" defaultValue={p.work_zone}>{[...new Set([p.work_zone,"UTC",...(Intl.supportedValuesOf?.("timeZone")||[])])].map(z=><option key={z}>{z}</option>)}</select></label>
 <div className="p2p-pair">{["opens","closes"].map((k,i)=><label key={k}>{i?tr("Close","শেষ"):tr("Open","শুরু")}<input required className="aa-input" type="time" name={k} defaultValue={p[k]}/></label>)}</div>
 <small>{tr("Equal times mean all day. Holiday mode pauses new orders.","একই সময় মানে সারাদিন। ছুটিতে নতুন অর্ডার বন্ধ থাকবে।")}</small>
 <div className="p2p-pair">{["available","holiday"].map((k,i)=><label key={k}><input type="checkbox" name={k} defaultChecked={!!Number(p[k])}/>{i?tr("Holiday","ছুটি"):tr("Available","চালু")}</label>)}</div>
 <Btn className="aa-btn aa-btn--primary" disabled={busy} type="submit">{tr("Save availability","সময় সেভ করুন")}</Btn>
 <span role="status">{msg}</span></form></div></details>
}
