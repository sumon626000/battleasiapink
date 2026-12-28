function Identity({id,admin=false,status,refresh}){
 const [doc,show]=R.useState(),[error,fail]=R.useState(""),[busy,lock]=R.useState(false)
 async function run(action,form){
  lock(true);fail("")
  try{
   let inputs={}
   if(form){
    const file=form.image.files[0]
    if(!file||file.size>1048576)throw Error("Choose an image up to 1 MB.")
    const url=await new Promise((ok,no)=>{const reader=new FileReader();reader.onload=()=>ok(reader.result);reader.onerror=no;reader.readAsDataURL(file)})
    inputs={image:url.split(",")[1],kind:form.kind.value,consent:form.consent.checked}
   }
   const result=await api(admin,"/manual",{agent_id:id,action,revision:doc?.revision,...inputs})
   if(action==="inspect")show(result)
   else{show(null);await refresh()}
  }catch(e){fail(e.message||"Review failed")}finally{lock(false)}
 }
 return <section className="ad-stack"><strong>Identity document · {status||"Not submitted"}</strong>
 {error&&<p role="alert">{error}</p>}
 {admin&&status==="pending"&&(doc?<><span>{doc.kind} · DOB {doc.dob}</span>
 <img alt="Private document" style={{maxWidth:"100%",maxHeight:460}} src={"data:image/jpeg;base64,"+doc.image}/>
 <div className="ad-actions"><Btn disabled={busy} onClick={()=>show(null)}>Hide</Btn>{["reject","approve"].map(k=><Btn key={k} disabled={busy} onClick={()=>{if(confirm(k+" document after checking applicant, country and date of birth?"))run(k)}}>{k}</Btn>)}</div></>:<Btn disabled={busy} onClick={()=>run("inspect")}>Review document</Btn>)}
 {!admin&&(!status||status==="rejected")&&<form onSubmit={e=>{e.preventDefault();run("upload",e.currentTarget)}}>
 <label>Document<select className="aa-input" name="kind"><option value="national_id">National ID</option><option value="passport">Passport</option></select></label>
 <label>JPG, PNG or WebP · up to 1 MB<input required type="file" name="image" accept="image/jpeg,image/png,image/webp"/></label>
 <label><input required type="checkbox" name="consent"/> I consent to manual identity review. The image is removed from the review record after a decision or after 7 days pending review.</label>
 <Btn type="submit" disabled={busy}>Submit privately</Btn></form>}
 </section>
}
function ManualThread({admin,id,order,role}){
 const [rows,set]=R.useState([]),[error,fail]=R.useState(""),[busy,lock]=R.useState(false)
 const seq=R.useRef(0)
 async function read(form){
  const n=++seq.current
  try{
   if(form)lock(true)
   const result=await api(admin,"/manual",{agent_id:id,order_id:order.id,action:form?"message":"thread",body:form?.body.value})
   if(form)form.reset()
   if(n===seq.current){set(result.messages);fail("")}
  }catch(e){fail(e.message)}finally{if(form)lock(false)}
 }
 R.useEffect(()=>{read();const timer=setInterval(()=>{if(!document.hidden)read()},12000);return ()=>clearInterval(timer)},[])
 return <div className="ad-thread ad-stack">
 <ChatLog last={rows.at(-1)?.id}>{!rows.length&&"No messages yet"}{rows.map(m=><p data-self={role===m.role} key={m.id}><b>{m.role}</b> · {m.created_at}<br/>{m.body}</p>)}</ChatLog>
 {error&&<p role="alert">{error}</p>}
 {!["completed","cancelled"].includes(order.status)&&<form onSubmit={e=>{e.preventDefault();read(e.currentTarget)}}><label>Never share PINs, OTPs or ID images<textarea className="aa-input" required maxLength={800} name="body"/></label><Btn type="submit" disabled={busy}>Send</Btn></form>}</div>
}
function ManualOrders({id,role}){
 const admin=role==="admin",agent=role==="agent"
 const [data,set]=R.useState(),[error,fail]=R.useState(""),[busy,lock]=R.useState(false),[amount,update]=R.useState(""),[chat,open]=R.useState(0)
 const pin=R.useRef(),seq=R.useRef(0),requestId=R.useRef()
 async function load(page=1){
  const n=++seq.current
  try{const d=await api(admin,"/manual?agent_id="+id+"&page="+page);if(n===seq.current){set(d);fail("")}}
  catch(e){if(n===seq.current)fail(e.message)}
 }
 R.useEffect(()=>{load()},[id])
 async function act(action,o,extra={}){
  if(busy)return
  if(!admin&&!pin.current?.value){pin.current?.focus();return fail("Enter your wallet PIN for this action.")}
  if(admin&&action!=="settle"){extra.reason=prompt("Resolution reason (5–180 characters)");if(!extra.reason)return}
  if(action==="paid"){extra.reference=prompt("Payment reference (6–64 letters, digits or hyphens)");if(!extra.reference)return}
  const detail=o?"AG-"+o.id+" · "+o.amount+" BAC · "+o.price+" "+o.currency:extra.side+" "+extra.amount+" BAC · "+extra.price+" "+data.currency
  if(!confirm(detail+"\n"+(action==="release"?"Confirm receipt in your own account before releasing BAC.":action==="reserve"?"On acceptance the seller’s BAC will be held. Continue?":action+"?")))return
  lock(true);fail("")
  try{
   await api(admin,"/manual",{action,agent_id:id,order_id:o?.id,walletPin:pin.current?.value,...extra})
   requestId.current=null;update("");await load(o?data.orders.current_page:1)
  }catch(e){fail(e.message)}finally{if(pin.current)pin.current.value="";lock(false)}
 }
 if(!data)return <p role="status">{error||"Loading orders…"}</p>
 const price=data.rate>0?(Number(amount)/data.rate).toFixed(2):null
 return <section className="ad-stack ad-manual">
 <div className="agent-line"><strong>{data.business} · Manual BAC orders</strong><Btn disabled={busy} onClick={()=>load(data.orders.current_page)}>Refresh</Btn></div>
 {data.stats&&<div className="agent-metrics">{Object.entries(data.stats).map(([k,v])=><div key={k}>{k}<strong>{v} BAC</strong></div>)}</div>}
 {!admin&&<label>Wallet PIN · required for each transaction<input ref={pin} className="aa-input" type="password" inputMode="numeric" autoComplete="off"/></label>}
 {data.enabled&&<><small>{data.methods?data.methods+" · ":""}{price?"1 "+data.currency+" = "+data.rate+" BAC":"Rate unavailable"}</small>
 <form onSubmit={e=>{e.preventDefault();requestId.current??=crypto.randomUUID();act("reserve",null,{...fields(e.currentTarget),price,request_id:requestId.current})}} onChange={()=>requestId.current=null}>
 <label>Direction<select className="aa-input" name="side"><option value="buy">Buy BAC</option><option value="sell">Sell BAC</option></select></label>
 <label>Amount in BAC<input name="amount" value={amount} onChange={e=>update(e.target.value)} className="aa-input" type="number" min="1" max="400000" required/></label>
 <Btn type="submit" disabled={busy||!(price>0)}>Request · {price} {data.currency}</Btn></form></>}
 {error&&<p role="alert">{error}</p>}
 {!data.orders.total&&<small>No manual orders yet.</small>}
 {data.orders.data.map(o=>{
  const action=(k,l)=><Btn disabled={busy} onClick={()=>act(k,o)}>{l}</Btn>
  return <article className="ad-stack ad-notice" key={o.id}>
  <div className="agent-line"><strong>AG-{o.id} · {admin?"Customer "+o.side:o.seller?"Sell":"Buy"} · {o.amount} BAC</strong><b>{o.price} {o.currency}</b></div>
  <small>{o.status} {["requested","reserved"].includes(o.status)&&" · Deadline "+new Date(o.expires_at).toLocaleString()} {o.payment_ref&&" · Ref "+o.payment_ref}</small>
  {o.commission!=null&&<small>Commission · {o.commission} BAC {o.settled_at&&" · Paid"}</small>}
  {o.status==="reserved"&&<small>Seller BAC held. Confirm the receiving account in chat before paying. If payment was sent, never cancel. Open a dispute instead.</small>}
  <div className="ad-actions">
  {agent&&o.status==="requested"&&action("accept","Accept & hold BAC")}
  {!admin&&(o.status==="requested"||(!o.seller&&o.status==="reserved"))&&action("cancel","Cancel unpaid")}
  {!admin&&!o.seller&&o.status==="reserved"&&action("paid","I paid")}
  {!admin&&o.seller&&o.status==="paid"&&action("release","Confirm receipt & release")}
  {!admin&&["paid","reserved"].includes(o.status)&&action("dispute","Open dispute")}
  {admin&&o.status==="disputed"&&<>{action("cancel","Refund seller")}{action("release","Release to buyer")}</>}
  {admin&&o.status==="completed"&&!o.settled_at&&o.commission>0&&action("settle","Pay commission")}
  <Btn onClick={()=>open(chat===o.id?0:o.id)}>{chat===o.id?"Close chat":"Order chat"}</Btn></div>
  {chat===o.id&&<ManualThread admin={admin} id={id} order={o} role={role}/>}
  </article>
 })}
 <Pager list={data.orders} change={load}/></section>
}
function ManualMarket({a}){
 const [data,set]=R.useState(),[id,choose]=R.useState(0),[error,fail]=R.useState("")
 R.useEffect(()=>{api(false,"/manual").then(set).catch(e=>fail(e.message))},[])
 return <details className="agent-box"><summary>Manual BAC trading</summary><div className="agent-content">
 {error&&<p role="alert">{error}</p>}
 {a&&<Btn onClick={()=>choose(a.id)}>My agent desk</Btn>}
 {data?.offers.map(x=><Btn key={x.id} onClick={()=>choose(x.id)}>{x.business} · {x.language} · {x.methods}</Btn>)}
 {data?.history.map(n=><Btn key={n} onClick={()=>choose(n)}>Order history · Agent #{n}</Btn>)}
 {data&&!a&&!data.offers.length&&!data.history.length&&<small>No active agents for this country.</small>}
 {id>0&&<ManualOrders key={id} id={id} role={a?.id===id?"agent":"customer"}/>}</div></details>
}
