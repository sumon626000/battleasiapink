function Marketplace({bn}){
 const [data,set]=R.useState(null),[id,choose]=R.useState(0),[error,fail]=R.useState("")
 async function load(page=1,lang=""){
  try{set(await api(false,"/desk?page="+page+"&language="+encodeURIComponent(lang)+"&minimum="+encodeURIComponent(minimum.current.value)+"&method="+encodeURIComponent(method.current.value)+"&online="+Number(online.current.checked)));fail("")}catch(e){fail(e.message)}
 }
 const minimum=R.useRef(),ref=R.useRef(),method=R.useRef(),online=R.useRef()
 R.useEffect(()=>{load()},[])
 return <div className="ad-stack">
 {id>0&&<><Btn onClick={()=>choose(0)}>← All agents</Btn><Desk customer id={id} key={id} bn={bn} refresh={()=>load(data.agents.current_page,ref.current.value)}/></>}
 <div className="ad-stack" hidden={!!id} style={id?{display:"none"}:{}}>
 <form className="ad-filters" onSubmit={e=>{e.preventDefault();choose(0);load(1,ref.current.value)}}><label>Language<input ref={ref} className="aa-input" placeholder="English"/></label><label>Payment method<input ref={method} className="aa-input" maxLength="50"/></label><label>Min stock<input type="number" min="0" className="aa-input" ref={minimum} placeholder="BAC"/></label><label><input ref={online} type="checkbox"/>Online only</label><Btn type="submit">Filter</Btn></form>
 {error&&<p role="alert">{error}</p>}
 {data&&<><strong>Test balance · {data.balance} BAC</strong>
 {!data.agents.total&&<div className="ad-notice" role="status">{bn?"এই অঞ্চলে কোনো এজেন্ট পাওয়া যায়নি। ফিল্টার বদলে দেখুন।":"No agents match in your region. Try different filters."}</div>}
 <div className="ad-cards">{data.agents.data.map(x=><MarketCard key={x.id} x={x} bn={bn} onPick={()=>choose(x.id)}/>)}</div>
 <Pager list={data.agents} change={p=>{choose(0);load(p,ref.current.value)}}/></>}
 {data?.previous?.map(x=><Btn key={x.agent_id} onClick={()=>choose(x.agent_id)}>My orders · Agent #{x.agent_id}</Btn>)}
 </div></div>
}
export function AgentPanel({bn}){
 const [country,pick]=R.useState("")
 const [d,set]=R.useState(null),[busy,lock]=R.useState(false),[error,fail]=R.useState(""),[open,toggle]=R.useState(false)
 const tr=(en,bd)=>bn?bd:en
 async function load(body){
  lock(true);fail("")
  try{if(body)await api(false,"/apply",body);set(await api(false,""))}catch(e){fail(e.message||"Please retry")}finally{lock(false)}
 }
 R.useEffect(()=>{load()},[])
 const a=d?.application
 const input=(name,en,bd,props={})=><label>{tr(en,bd)}<input className="aa-input" required name={name} {...props}/></label>
 return <>
 {d?.sandbox&&<div className="agent-box ad-launch">{(d.agent||a?.status==="sandbox")&&<a href={agentLink("home")}>{tr("Agent dashboard","এজেন্ট ড্যাশবোর্ড")} →</a>}<a href={agentLink("market")}>{tr("Agent marketplace","এজেন্ট মার্কেটপ্লেস")} →</a></div>}
 <details className="agent-box" onToggle={e=>toggle(e.currentTarget.open)}>
 <summary>{a?tr("Agent centre","এজেন্ট সেন্টার"):tr("Become a BAC agent","BAC এজেন্ট হোন")}<span>{a?.status||tr("Apply now","আবেদন করুন")}</span></summary>
 <div className="agent-content">
 {error&&<p role="alert">{error}</p>}
 {d&&(!a||a.status==="rejected")&&<form className="ad-form" onSubmit={e=>{e.preventDefault();load(fields(e.currentTarget))}}>
 {input("name","Full name","পূর্ণ নাম",{maxLength:80})}
 {input("business","Business (optional)","প্রতিষ্ঠান (ঐচ্ছিক)",{required:false,minLength:3,maxLength:100})}
 <label>{tr("Country","দেশ")}<select className="aa-input" name="country" required value={country||d.country||""} onChange={e=>pick(e.target.value)}>
 <option value="">Select market</option>{d.markets.filter(m=>!d.country||d.country===m.country).map(m=><option key={m.country} value={m.country}>{m.name} · {m.currency}</option>)}</select></label>
 {d.country&&!d.markets.some(m=>m.country===d.country)&&<p>Applications are closed for this market.</p>}
 {input("city","City","শহর",{maxLength:70})}
 {input("language","Preferred language","ভাষা",{maxLength:40,list:"ad-languages"})}
 <datalist id="ad-languages">{d.markets.find(m=>m.country===(country||d.country))?.languages.split(",").map(l=><option key={l}>{l}</option>)}</datalist>
 {input("volume","Expected BAC / month","মাসিক BAC",{type:"number",min:1,max:100000000})}
 <p>{tr("Provide WhatsApp or Telegram for review.","যোগাযোগের জন্য WhatsApp অথবা Telegram দিন।")}</p>
 {input("whatsapp","WhatsApp (+country code)","WhatsApp (+দেশের কোড)",{required:false,type:"tel"})}
 {input("telegram","Telegram","Telegram",{required:false})}
 {input("methods","Payment methods only","পেমেন্ট পদ্ধতির নাম",{maxLength:150})}
 {input("experience","Experience (optional)","অভিজ্ঞতা (ঐচ্ছিক)",{required:false,maxLength:500})}
 <label><input type="checkbox" required name="consent" value="1"/>{tr("I agree to admin contact. Do not send ID documents or passwords.","অ্যাডমিনের যোগাযোগে সম্মত। পরিচয়পত্র বা পাসওয়ার্ড পাঠাবেন না।")}</label>
 <Btn type="submit" disabled={busy}>{tr("Submit application","আবেদন পাঠান")}</Btn></form>}
 <Btn disabled={busy} onClick={()=>load()}>{tr("Refresh status","অবস্থা দেখুন")}</Btn>
 {open&&a&&<Desk id={a.id} bn={bn} tab="account"/>}
 </div></details>
 {d?.manual&&<ManualMarket a={a}/>}
 {d?.agent&&<Sales bn={bn}/>}

 </>
}
