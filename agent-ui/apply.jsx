function Marketplace({bn}){
 const [data,set]=R.useState(null),[id,choose]=R.useState(0),[error,fail]=R.useState("")
 const tr=(en,bd)=>bn?bd:en
 const [loading,pending]=R.useState(true)
 const request=R.useRef(0)
 async function load(page=1,lang=""){
  const seq=++request.current
  const params=new URLSearchParams({page,language:lang.trim(),minimum:minimum.current.value,method:method.current.value.trim(),online:Number(online.current.checked)})
  pending(true);fail("")
  try{
   const result=await api(false,"/desk?"+params)
   if(seq===request.current)set(result)
  }catch(e){if(seq===request.current){fail(e.message);set(null)}}
  finally{if(seq===request.current)pending(false)}
 }
 const minimum=R.useRef(),ref=R.useRef(),method=R.useRef(),online=R.useRef()
 R.useEffect(()=>{load()},[])
 return <div className="ad-stack">
 {id>0&&<><Btn onClick={()=>choose(0)}>← {tr("All agents","সব এজেন্ট")}</Btn><Desk customer id={id} key={id} bn={bn} refresh={()=>load(data.agents.current_page,ref.current.value)}/></>}
 <div className="ad-stack" hidden={!!id} style={id?{display:"none"}:{}}>
 <form className="ad-filters market-search" onSubmit={e=>{e.preventDefault();load(1,ref.current.value)}}>
  <label>{tr("Language","ভাষা")}<input ref={ref} className="aa-input" placeholder={tr("English","বাংলা")}/></label>
  <label>{tr("Payment method","পেমেন্ট মাধ্যম")}<input ref={method} className="aa-input" maxLength="50"/></label>
  <label>{tr("Min stock","ন্যূনতম স্টক")}<input type="number" inputMode="numeric" min="0" className="aa-input" ref={minimum} placeholder="BAC"/></label>
  <label><input ref={online} type="checkbox"/>{tr("Online only","শুধু অনলাইন")}</label>
  <div className="market-actions"><button className="aa-btn aa-btn--primary" type="submit" disabled={loading}>{tr("Find agents","খুঁজুন")}</button>
  <Btn onClick={e=>{e.currentTarget.form.reset();load()}}>{tr("Clear","মুছুন")}</Btn></div>
 </form>
 {loading&&<p role="status">{tr("Finding agents…","এজেন্ট খোঁজা হচ্ছে…")}</p>}
 {error&&<p role="alert">{error}</p>}
 {!loading&&data&&<><div className="market-summary"><strong>{tr("Agents","এজেন্ট")} · {data.agents.total}</strong><span className="market-stock">{tr("Test balance","টেস্ট ব্যালেন্স")} <img src="/assets/bac-coin.webp?v=13" width="20" height="20" alt="BAC"/>{data.balance}</span></div>
 {!data.agents.total&&<div className="ad-notice market-empty" role="status"><NavGlyph tab="market"/><strong>{tr("No matching agents in your region","আপনার অঞ্চলে কোনো এজেন্ট মেলেনি")}</strong><span>{tr("Clear filters or check again later.","ফিল্টার মুছুন অথবা পরে আবার দেখুন।")}</span></div>}
 <div className="ad-cards">{data.agents.data.map(x=><MarketCard key={x.id} x={x} bn={bn} onPick={()=>choose(x.id)}/>)}</div>
 <Pager list={data.agents} change={p=>{choose(0);load(p,ref.current.value)}}/></>}
 {data?.previous?.map(x=><Btn key={x.agent_id} onClick={()=>choose(x.agent_id)}>{tr("My orders · Agent","আমার অর্ডার · এজেন্ট")} #{x.agent_id}</Btn>)}
 </div></div>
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
 const a=d?.application
 const closed=!!d&&(!d.markets.length||!!d.country&&!d.markets.some(m=>m.country===d.country))
 const input=(name,en,bd,props={})=><label>{tr(en,bd)}<input className="aa-input" required name={name} {...props}/></label>
 return <>
 {d?.sandbox&&<div className="agent-box ad-launch">{(d.agent||a?.status==="sandbox")&&<a href={agentLink("home")}><NavGlyph tab="home"/>{tr("Agent dashboard","এজেন্ট ড্যাশবোর্ড")} →</a>}<a href={agentLink("market")}><NavGlyph tab="market"/>{tr("Agent marketplace","এজেন্ট মার্কেটপ্লেস")} →</a></div>}
 <details className="agent-box" open={open} onToggle={e=>{if(e.target===e.currentTarget)toggle(e.currentTarget.open)}}>
 <summary>{expanded&&a?tr("Application & verification","আবেদন ও যাচাই"):a?tr("Agent centre","এজেন্ট সেন্টার"):tr("Become a BAC agent","BAC এজেন্ট হোন")}<span>{a?.status||tr("Apply now","আবেদন করুন")}</span></summary>
 <div className="agent-content">
 {error&&<p role="alert">{error}</p>}
 {a&&<div className="application-state">{a.status==="sandbox"?tr("Test access only. Identity documents are not needed in sandbox.","শুধু টেস্ট অ্যাক্সেস। স্যান্ডবক্সে পরিচয়পত্র প্রয়োজন নেই।"):a.status==="pending"?tr("Application received. Check messages for updates.","আবেদন জমা হয়েছে। বার্তায় আপডেট দেখুন।"):null}</div>}
 {d&&(!a||a.status==="rejected")&&<form className="ad-form agent-application" onSubmit={e=>{
 e.preventDefault()
 if(closed||busy)return
 const values=fields(e.currentTarget)
 for(const key of Object.keys(values))values[key]=values[key].trim()
 if(!values.whatsapp&&!values.telegram){
  fail(tr("Add WhatsApp or Telegram.","WhatsApp অথবা Telegram দিন।"))
  e.currentTarget.elements.whatsapp.focus()
  return
 }
 load(values)
 }}>
 <strong className="apply-heading">{tr("Applicant details","আবেদনকারীর তথ্য")}</strong>
 {input("name","Full name","পূর্ণ নাম",{minLength:2,maxLength:80,autoComplete:"name"})}
 {input("business","Business (optional)","প্রতিষ্ঠান (ঐচ্ছিক)",{required:false,minLength:3,maxLength:100})}
 <label>{tr("Country","দেশ")}<select className="aa-input" name="country" required value={country||d.country||""} onChange={e=>pick(e.target.value)}>
 <option value="">{tr("Select market","দেশ বাছুন")}</option>{d.markets.filter(m=>!d.country||d.country===m.country).map(m=><option key={m.country} value={m.country}>{m.name} · {m.currency}</option>)}</select></label>
 {closed&&<p role="status">{tr("Applications are closed for this market.","এই দেশে আবেদন বন্ধ রয়েছে।")}</p>}
 {input("city","City","শহর",{maxLength:70})}
 {input("language","Preferred language","ভাষা",{maxLength:40,list:"ad-languages"})}
 <datalist id="ad-languages">{d.markets.find(m=>m.country===(country||d.country))?.languages?.split(",").map(l=><option key={l}>{l}</option>)}</datalist>
 {input("volume","Expected BAC / month","মাসিক BAC",{type:"number",min:1,max:100000000})}
 <p>{tr("Provide WhatsApp or Telegram for review.","যোগাযোগের জন্য WhatsApp অথবা Telegram দিন।")}</p>
 {input("whatsapp","WhatsApp (+country code)","WhatsApp (+দেশের কোড)",{required:false,type:"tel",pattern:"[+][1-9][0-9]{7,14}",placeholder:"+880…",maxLength:16})}
 {input("telegram","Telegram","Telegram",{required:false,pattern:"@?[a-zA-Z0-9_]{5,32}",placeholder:"@username",maxLength:33})}
 {input("methods","Payment methods only","পেমেন্ট পদ্ধতির নাম",{maxLength:150})}
 {input("experience","Experience (optional)","অভিজ্ঞতা (ঐচ্ছিক)",{required:false,maxLength:500})}
 <label><input type="checkbox" required name="consent" value="1"/>{tr("I agree to admin contact. Do not send ID documents or passwords.","অ্যাডমিনের যোগাযোগে সম্মত। পরিচয়পত্র বা পাসওয়ার্ড পাঠাবেন না।")}</label>
 <Btn type="submit" disabled={busy||closed}>{tr("Submit application","আবেদন পাঠান")}</Btn></form>}
 <Btn disabled={busy} onClick={()=>load()}>{tr("Refresh status","অবস্থা দেখুন")}</Btn>
 {open&&a&&<Desk id={a.id} bn={bn} tab="account" applicationStatus={a.status}/>}
 </div></details>
 {d?.manual&&<ManualMarket a={d.agent}/>}
 {d?.agent&&<Sales bn={bn}/>}

 </>
}
