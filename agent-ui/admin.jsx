import {i as react} from "./react-BXM82Vr3.js"
import {X as request,S as permission,$ as key} from "./index-CxPszaRQ.js"
const R=react()
const states={sandbox:['suspended'],pending:["review","rejected"],review:["contacted","rejected"],contacted:["verification","rejected"],verification:["approved","rejected"],approved:["suspended","frozen"],suspended:["approved","frozen"],frozen:["suspended"],rejected:[]}
export function AgentReview(){
 const [marketQuery,findMarket]=R.useState("")
 const [notice,notify]=R.useState("")
 const [queue,changeQueue]=R.useState("")
 const [list,set]=R.useState(null),[busy,lock]=R.useState(false),[error,fail]=R.useState(""),[id,choose]=R.useState(0)
 const filter=R.useRef()
 async function decide(record,status){
  if(!confirm("Mark date-of-birth review "+status+" for player #"+record.user_id+"?"))return
  lock(true);fail("")
  try{
   await request("/api/v3/integrity/kyc/"+record.id,{method:"PATCH",body:JSON.stringify({status,expected_dob:record.date_of_birth}),idempotencyKey:key()})
   await run(list.current_page)
  }catch(e){fail(e.message||"Review failed")}finally{lock(false)}
 }
 if(!permission("wallet.config"))return null
 async function run(page=1,path,body){
  lock(true);fail("");notify("")
  try{
   if(body)await api(true,path,body)
   const args=fields(filter.current)
   set(await api(true,"?page="+page+"&"+new URLSearchParams(args)))
   changeQueue(args.queue)
   if(body?.action==="add_market"){findMarket(body.country);notify("Market created. Applications and trading are off.")}else if(body?.action==="payout_methods"||body?.action==="market"||body?.action==="pause_all")notify("Market settings saved.")
  }catch(e){fail(e.message||"Refresh and retry")}finally{lock(false)}
 }
 return <details className="agent-box agent-console" onToggle={e=>{if(e.target!==e.currentTarget)return;if(e.currentTarget.open)run();else choose(0)}}>
 <summary>BAC agents <span>Applications & controls</span></summary>
 <div className="agent-content">
 {list?.summary&&<AgentMonitor summary={list.summary}/>}
 {list?.trialEnabled&&<GatewayTrials/>}
 <details className="admin-group"><summary>Manual deposits</summary>
 <div className="ad-actions">{[["/wallet/channels","Payment methods"],["/wallet/currencies","Rates"],["/payments/wallet","Receiving wallets"],["/payments/deposit","Review deposits"]].map(([path,label])=><a className="aa-btn aa-btn--outline" href={path} key={path}>{label}</a>)}</div>
 <small>A rate and receiving wallet are required. Confirm the transaction in your merchant account before approval. Market switches below control agents only.</small>
 </details>
 <details className="admin-group"><summary>P2P · Countries & access {list&&<span>{list.markets.filter(m=>Number(m.enabled)).length} / {list.markets.length} active</span>}</summary>
 <div className="p2p-admin">
 <p>Enable a market to accept applications. Manual orders need a separate trading switch and an active wallet rate. Pausing a market turns off both switches. Existing orders remain accessible.</p>
 {list&&<strong>Server trading · {list.manualEnabled?"Enabled":"Off"}</strong>}
 <details><summary>Add a country</summary>
 <form onSubmit={e=>{e.preventDefault();const args=fields(e.currentTarget);if(confirm("Create "+args.country+" with "+args.currency+"? This will not enable trading."))run(1,"/desk",{action:"add_market",...args})}}>
 <label>Country<select name="country" required defaultValue=""><option value="">Select country</option>{Object.entries(list?.countryOptions||{}).filter(([code])=>!list.markets.some(m=>m.country===code)).map(([code,[name]])=><option key={code} value={code}>{name} ({code})</option>)}</select></label>
 <label>Wallet currency<select required name="currency" defaultValue=""><option value="">Choose currency</option>{list?.currencyOptions?.map(c=><option key={c}>{c}</option>)}</select></label>
 <label>Languages<input name="languages" placeholder="English, Hindi" required maxLength={255}/></label>
 <Btn type="submit" disabled={busy}>Create paused market</Btn></form></details>
 {notice&&<span role="status">{notice}</span>}
 <input type="search" aria-label="Filter markets" placeholder="Search country, code or currency" value={marketQuery} onChange={e=>findMarket(e.target.value)}/>
 {list&&!list.markets.some(m=>[m.country,m.name,m.currency].join(" ").toLowerCase().includes(marketQuery.trim().toLowerCase()))&&<small>No matching markets</small>}
 </div>
 <div className="agent-line"><strong>Applications & new orders</strong>
 <Btn className="ad-pause" disabled={busy||!list?.markets.some(m=>Number(m.enabled))} onClick={()=>{if(confirm("Pause all agent markets? Existing orders remain available for resolution."))run(1,"/desk",{action:"pause_all"})}}>Pause all agent markets</Btn></div>
 <div className="ad-info">{list?.markets.filter(m=>[m.country,m.name,m.currency].join(" ").toLowerCase().includes(marketQuery.trim().toLowerCase())).map(m=><div className="ad-stack" key={m.country}><b>{m.name} · {m.currency}</b><small>{m.languages}</small><strong>{+m.enabled?"Applications open":"Paused"} · {+m.manual_trading&&+m.enabled&&list.manualEnabled?"Trading enabled":"Trading off"}</strong><small>{Number(m.rate)>0?"1 "+m.currency+" = "+Number(m.rate)+" BAC":"No rate"}</small><small>{m.manual?.join(", ")||"No receiving method"}</small>
 <details><summary>Order timers & commission</summary>
 <form key={[m.country,m.accept_minutes,m.payment_minutes,m.review_minutes,m.trial_minutes,m.market_bps].join(":")} className="ad-stack" onSubmit={e=>{
   e.preventDefault()
   const values=fields(e.currentTarget)
   const market_bps=values.percent===""?null:Math.round(Number(values.percent)*100)
   delete values.percent
   if(confirm("Apply these rules to new orders in "+m.name+"?"))run(list.current_page,"/desk",{...values,action:"order_policy",country:m.country,market_bps})
 }}>
 <small>Minutes per stage · New orders only</small>
 {[["accept_minutes","Agent acceptance"],["payment_minutes","Buyer payment"],["review_minutes","Seller confirmation"],["trial_minutes","Sandbox payment"]].map(([k,label])=><label key={k}>{label}<input name={k} type="number" className="aa-input" required min="1" max="1440" defaultValue={m[k]}/></label>)}
 <label>Country commission (%)<input className="aa-input" name="percent" type="number" min="0" max="100" step="0.01" placeholder="Use agent rates" defaultValue={m.market_bps==null?"":Number(m.market_bps)/100}/></label>
 <small>Leave blank for agent rates. A country rate replaces fixed and tier commissions on both sides. Zero disables commission.</small>
 <button className="aa-btn aa-btn--primary" disabled={busy}>Save order rules</button></form></details>
 <details><summary>P2P payout methods · {m.payout_methods?.split(",").length||0}</summary>
 <form key={m.payout_methods||"empty"} onSubmit={e=>{e.preventDefault();const methods=e.currentTarget.elements.methods.value.split(",").map(x=>x.trim()).filter(Boolean);if(confirm("Save payout options for "+m.name+"? Removed methods become unavailable."))run(list.current_page,"/desk",{action:"payout_methods",country:m.country,methods})}}>
 <label>Methods for {m.country}<input className="aa-input" name="methods" defaultValue={m.payout_methods||""} placeholder="bKash, Nagad, Bank transfer" maxLength={512}/></label>
 <small>Up to 12 comma-separated names. Leave blank to disable. Does not enable trading.</small>
 <button className="aa-btn aa-btn--primary" type="submit" disabled={busy}>Save methods</button></form></details><Btn disabled={busy} onClick={()=>{if(confirm("Change access for "+m.name+"? Existing order support remains available."))run(list.current_page,"/desk",{action:"market",country:m.country,enabled:!Number(m.enabled)})}}>{+m.enabled?"Disable":"Enable"} · {m.country}</Btn><Btn disabled={busy||(!+m.manual_trading&&(!+m.enabled||!list.manualEnabled||!(Number(m.rate)>0)))} onClick={()=>{if(confirm("Change manual wallet trading for "+m.name+"?"))run(list.current_page,"/manual",{action:"market",country:m.country,enabled:!Number(m.manual_trading)})}}>{+m.manual_trading?"Pause":"Enable"} manual trades</Btn></div>)}</div>
 </details>
 <strong>Application & order queues</strong>
 <small>Suspending or freezing closes unaccepted requests and sends held BAC to review. Check evidence under Manual disputes. Restore access through Suspended → Approved, then grant P2P again.</small>
 <form ref={filter} onSubmit={e=>{e.preventDefault();choose(0);run()}}>
 <label>Queue<select name="queue" className="aa-input"><option value="">All queues</option><option value="review">Needs review</option><option value="cases">Manual disputes</option><option value="overdue">Past deadline</option><option value="holds">On hold</option>{list?.trialEnabled&&<><option value="disputed">Disputes</option><option value="settlement">Settlement requests</option></>}</select></label>
 <label>Agent ID<input className="aa-input" name="agent" type="number" min="1"/></label>
 <label>Status<select name="status" className="aa-input"><option value="">All statuses</option>{Object.keys(states).map(s=><option key={s}>{s}</option>)}</select></label>
 <label>Country<select className="aa-input" name="country"><option value="">All countries</option>{list?.markets.map(m=><option key={m.country} value={m.country}>{m.name}</option>)}</select></label>
 <Btn type="submit" disabled={busy}>Refresh</Btn>
 <Btn disabled={busy} onClick={()=>{filter.current.reset();choose(0);run()}}>Clear filters</Btn></form>
 <details className="admin-group"><summary>Nominate an agent</summary>
 <form onSubmit={e=>{e.preventDefault();run(1,"",fields(e.currentTarget))}}>
 <label>Player ID<input className="aa-input" name="user_id" type="number" min="1" required/></label>
 <label>Business name<input className="aa-input" name="business" minLength="3" maxLength="100" required/></label>
 <Btn type="submit" disabled={busy}>Nominate</Btn></form></details>
 {error&&<p role="alert">{error}</p>}
 <strong role="status">{busy?"Updating…":list?list.total===0?"No applications match these filters":list.total+(list.total===1?" record":" records") :error?"Unable to load applications":"Loading applications…"}</strong>
 {list?.data.map(a=><section className="ad-stack" key={a.id+"-"+a.version}>
 <Btn aria-expanded={id===a.id} disabled={busy} onClick={()=>choose(id===a.id?0:a.id)}>#{a.id} · {a.business} · {a.country} · User #{a.user_id} · {a.status}{Number(a.holds)>0?" · On hold":""}{Number(a.failed_logins)>=5?" · Login alert":""}{Number(a.unread)>0?" · "+a.unread+" unread":""}{Number(a.disputes)>0?" · "+a.disputes+" disputes":""}</Btn>
 {id===a.id&&<>
 {a.application&&<div className="ad-info">{Object.entries(a.application).map(([k,v])=><div key={k}><small>{k}</small><br/>{v||"—"}</div>)}</div>}
 <p>Last decision · {a.reason||"—"} · {a.verification_ref||"No verification reference"}</p>
 <div className="agent-checks"><span>KYC · {a.kyc_status||"none"}</span><span>{a.holds} open holds</span><span>{a.failed_logins} failed sign-ins · 15 min</span></div>
 {a.kyc&&<Identity admin id={a.id} status={a.identity} refresh={()=>run(list.current_page)}/>}
 {a.kyc?.status==="pending"&&<div className="ad-actions"><strong>Date-of-birth review · {a.kyc.date_of_birth}</strong><small>Confirm the record with the applicant. This does not verify an identity document.</small>{["approved","rejected"].map(s=><Btn key={s} disabled={busy} onClick={()=>decide(a.kyc,s)}>{s==="approved"?"Approve age record":"Reject"}</Btn>)}</div>}
 {Number(a.failed_logins)>=5&&<strong role="alert">Review recent sign-in attempts before approving.</strong>}
 <p>{+a.ready?"Account checks passed":"Check account status, email, phone, country, KYC, holds, PIN and 2FA"} · Contact via messages before marking contacted.</p>
 {states[a.status]?.length>0&&<form onSubmit={e=>{e.preventDefault();const status=e.nativeEvent.submitter.value;if(confirm(status+" · "+a.business+"?"))run(list.current_page,"/"+a.id,{...fields(e.currentTarget),status,version:a.version})}}>
 <label>Review reason<input name="reason" className="aa-input" required minLength="4" maxLength="250"/></label>
 {states[a.status].includes("approved")&&<label>KYC reference only<input name="verification_ref" className="aa-input" maxLength="80"/></label>}
 {states[a.status].map(s=><Btn type="submit" key={s} value={s} disabled={busy||(s==="approved"&&!Number(a.ready))}>{s}</Btn>)}</form>}
 <details className="admin-group"><summary>P2P permissions · {+a.p2p_enabled?"Granted":"Off"}</summary>
 <div className="p2p-admin"><p>Directions are from the agent’s perspective. Both approval and P2P permission are required. New agents start with a 100 BAC order cap.</p>
 <form onSubmit={e=>{e.preventDefault();const values=fields(e.currentTarget);for(const k of ["p2p_enabled","can_buy","can_sell"])values[k]=!!values[k];if(confirm("Change permissions for "+a.business+"?"))run(list.current_page,"/desk",{...values,agent_id:a.id,version:a.version,action:"p2p_access"})}}>
 {[["p2p_enabled","Allow P2P"],["can_buy","Agent buys BAC"],["can_sell","Agent sells BAC"]].map(([k,t])=><label key={k}><input type="checkbox" name={k} defaultChecked={!!+a[k]}/>{t}</label>)}
 {[["order_cap","Max BAC per order"],["deposit_required","Required deposit (BAC)"],["deposit_verified","Verified deposit (BAC)"]].map(([k,t],i)=><label key={k}>{t}<input required name={k} type="number" min={i?0:1} max={i?1000000:400000} defaultValue={a[k]}/></label>)}
 <label>Deposit reference<input name="deposit_reference" maxLength="80" defaultValue={a.deposit_reference||""}/></label>
 <label>Reason<input required name="reason" minLength="4" maxLength="200"/></label>
 <Btn disabled={busy} type="submit">Save P2P settings</Btn></form>
 <small>Record verified external deposits only. No wallet funds are moved. Insufficient deposits block orders.</small></div></details>
 <details className="admin-group"><summary>Commission & order limits</summary><small>100 basis points = 1%</small>
 <form onSubmit={e=>{e.preventDefault();if(confirm("Save commission and limits for future orders?"))run(list.current_page,"/desk",{...fields(e.currentTarget),action:"settings",agent_id:a.id,version:a.version})}}>
 <label>Language<input name="language" className="aa-input" required defaultValue={a.language||""}/></label>
 <label>Public payment methods<input className="aa-input" name="methods" maxLength="120" defaultValue={a.methods||""}/></label>
 <small>Commission = fixed BAC + percentage. Tier rate replaces base at threshold. Capped at order amount.</small>
 {[["fixed_bac","Fixed BAC",1000],["tier_min","Tier threshold · 0 off",400000],["tier_bps","Tier rate (bps)",10000],["commission_bps","Commission (bps)",10000],["daily_limit","Daily BAC · 0 disables",1000000],["add_stock","Add trial stock",1000000]].map(([k,l,m])=><label key={k}>{l}<input className="aa-input" required name={k} type="number" min="0" max={m} defaultValue={a[k]||0}/></label>)}
 <label>Reason<input name="reason" className="aa-input" required minLength="4"/></label>
 <Btn type="submit" disabled={busy}>Save rules</Btn></form></details>
 <ManualOrders role="admin" id={id} queue={queue} key={"manual"+queue}/><Desk admin id={id} queue={queue} key={queue}/></>}
 </section>)}
 <Pager list={list} change={p=>{choose(0);run(p)}}/>
 </div></details>
}

function GatewayTrials(){
 const [data,set]=R.useState(null),[busy,lock]=R.useState(false),[error,fail]=R.useState("")
 const next=R.useRef(null)
 async function run(body){
  if(busy)return
  lock(true);fail("")
  const url="/api/v3/wallet/gateway-trials"
  try{
   if(body){
    await request(url,{method:"POST",body:JSON.stringify(body),idempotencyKey:key()})
    if(body.action==="create")next.current=null
   }
   const result=await request(url)
   set(result.data??result)
  }catch(e){fail(e.message||"Unable to load trial")}finally{lock(false)}
 }
 return <details onToggle={e=>{e.stopPropagation();if(e.currentTarget.open)run()}}>
 <summary>Payment gateway · Sandbox</summary>
 <div className="ad-stack">
 <p className="ad-notice">Local simulation only. Uses the base exchange rate without channel fees. No funds move.</p>
 {error&&<p role="alert">{error}</p>}
 <div className="ad-info">{data?.markets.map(m=><div key={m.country}><strong>{m.name} · {m.currency}</strong><p>{Number(m.rate)>0?"1 "+m.currency+" = "+Number(m.rate)+" BAC":"Rate unavailable"}</p><small>{m.methods.join(", ")||"No deposit channel"}{!Number(m.enabled)?" · Paused":""}</small></div>)}</div>
 <form onChange={()=>{next.current=null}} onSubmit={e=>{e.preventDefault();next.current??=crypto.randomUUID();run({...fields(e.currentTarget),id:next.current,action:"create"})}}>
 <label>Market<select required name="country" className="aa-input">{data?.markets.map(m=><option key={m.country} disabled={!Number(m.enabled)||!(Number(m.rate)>0)} value={m.country}>{m.country} · {m.currency}</option>)}</select></label>
 <label>Test BAC<input name="bac" className="aa-input" type="number" required min="1" max="1000000" defaultValue="100"/></label>
 <Btn type="submit" disabled={busy||!data}>Create trial</Btn><Btn disabled={busy} onClick={()=>run()}>Refresh</Btn></form>
 {data?.orders.map(o=><div className="agent-line" key={o.id}>
 <span>{o.id.slice(0,8)} · {o.bac} BAC · {(o.amount_minor/10**o.decimals).toFixed(o.decimals)} {o.currency}</span>
 <b>{o.status}</b>
 {o.status==="pending"&&<div className="ad-actions">{["paid","failed"].map(action=><Btn key={action} disabled={busy} onClick={()=>run({action,id:o.id})}>Simulate {action}</Btn>)}</div>}
 </div>)}
 </div></details>
}

function AgentMonitor({summary:s}){
 const [query,search]=R.useState("")
 const audit=(s.audit||[]).filter(e=>[e.action,e.entity_type,e.entity_id,e.actor_id??"System",e.created_at].join(" ").toLowerCase().includes(query.trim().toLowerCase()))
 const o=s.orders
 const rows=[["Needs review",s.applications],["Approved",s.approved],["On hold",s.holds]]
 if(s.manual)rows.push(["Manual orders",s.manual.total],["Held BAC",s.manual.held],["Manual disputes",s.manual.cases],["Past deadline",s.manual.overdue],["Commission due",s.manual.due])
 if(o)rows.push(["Trial disputes",o.disputes],["Trial volume",o.volume],["Requested BAC",o.requested/10000],["Settled BAC",o.paid/10000])
 function download(){
  const text=["Metric,Value",...rows.map(r=>r.join(","))].join("\n")
  const link=document.createElement("a")
  link.href=URL.createObjectURL(new Blob([text],{type:"text/csv"}))
  link.download="agent-summary.csv"
  link.click()
  setTimeout(()=>URL.revokeObjectURL(link.href),1500)
 }
 return <div className="ad-stack"><div className="agent-line"><strong>All markets</strong><Btn onClick={download}>Export CSV</Btn></div>
 <div className="agent-metrics">{rows.map(([label,n])=><div key={label}>{label}<strong>{Number(n).toLocaleString("en",{maximumFractionDigits:4})}</strong></div>)}</div>
 {!!s.late_orders?.length&&<div className="ad-notice" role="status"><strong>Overdue orders · oldest 10 first</strong>
 <p>Check the expiry scheduler. Review held funds before release.</p>
 {s.late_orders.map(o=><div className="agent-line" key={o.id}><strong>#{o.id} · AG-{o.agent_id}</strong><span>{o.currency} · {o.status}</span><small>Deadline {o.expires_at} (server time)</small></div>)}</div>}
 {!!s.exposure?.length&&<details className="admin-group"><summary>Manual orders by payment currency</summary>
 {s.exposure.map(m=><div className="agent-line" key={m.currency}><strong>{m.currency}</strong><span>Held {m.held} BAC</span><span>Commission due {m.due} BAC</span><span>Disputes {m.disputes}</span><span>Overdue {m.overdue}</span></div>)}</details>}
 <details className="admin-group"><summary>Recent activity <span>{audit.length} / {s.audit?.length||0}</span></summary>
 <label>Search recent activity<input type="search" className="aa-input" placeholder="Action, record ID or actor" value={query} onChange={e=>search(e.target.value)}/></label>
 <ul className="admin-audit">{audit.map(e=><li key={e.id}><div><strong>{e.action}</strong><small>{e.entity_type} #{e.entity_id} · Actor {e.actor_id??"System"}</small></div>
 <time dateTime={e.created_at}>{e.created_at}</time></li>)}</ul>
 {!audit.length&&<p role="status">{query?"No matching activity":"No recent activity"}</p>}</details>
 </div>
}
