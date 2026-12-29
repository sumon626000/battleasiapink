function Identity({id,admin=false,status,refresh,bn=false}){
 const tr=(en,bd)=>bn?bd:en
 const [doc,show]=R.useState(),[error,fail]=R.useState(""),[busy,lock]=R.useState(false)
 async function run(action,form){
  lock(true);fail("")
  try{
   let inputs={}
   if(form){
    const file=form.image.files[0]
    if(!file?.size||file.size>1048576||!["image/jpeg","image/png","image/webp"].includes(file.type))
     throw Error(tr("Choose a JPG, PNG or WebP up to 1 MB.","১ এমবি পর্যন্ত JPG, PNG অথবা WebP বাছুন।"))
    const image=new Image(),localUrl=URL.createObjectURL(file)
    try{
     image.src=localUrl
     await image.decode().catch(()=>{throw Error(tr("Image cannot be read.","ছবি পড়া যাচ্ছে না।"))})
     if([image.naturalWidth,image.naturalHeight].some(n=>n<80||n>2048))
      throw Error(tr("Width and height must each be 80–2048 px.","প্রস্থ ও উচ্চতা আলাদাভাবে ৮০–২০৪৮ পিক্সেল হতে হবে।"))
    }finally{URL.revokeObjectURL(localUrl)}
    const url=await new Promise((ok,no)=>{const reader=new FileReader();reader.onload=()=>ok(reader.result);reader.onerror=no;reader.readAsDataURL(file)})
    inputs={image:url.split(",")[1],kind:form.kind.value,consent:form.consent.checked}
   }
   const result=await api(admin,"/manual",{agent_id:id,action,revision:doc?.revision,...inputs})
   if(action==="inspect")show(result)
   else{show(null);await refresh()}
  }catch(e){fail(e.message||"Review failed")}finally{lock(false)}
 }
 return <section className="ad-stack"><strong>{tr("Identity document","পরিচয়পত্র")} · {status||tr("Not submitted","জমা হয়নি")}</strong>
 {error&&<p role="alert">{error}</p>}
 {admin&&status==="pending"&&(doc?<><span>{doc.kind} · DOB {doc.dob}</span>
 <img alt="Private document" style={{maxWidth:"100%",maxHeight:460}} src={"data:image/jpeg;base64,"+doc.image}/>
 <div className="ad-actions"><Btn disabled={busy} onClick={()=>show(null)}>Hide</Btn>{["reject","approve"].map(k=><Btn key={k} disabled={busy} onClick={()=>{if(confirm(k+" document after checking applicant, country and date of birth?"))run(k)}}>{k}</Btn>)}</div></>:<Btn disabled={busy} onClick={()=>run("inspect")}>Review document</Btn>)}
 {!admin&&(!status||status==="rejected")&&<form className="identity-review" onSubmit={e=>{e.preventDefault();run("upload",e.currentTarget)}}>
 <label>Document<select className="aa-input" name="kind"><option value="national_id">National ID</option><option value="passport">Passport</option></select></label>
 <label>JPG, PNG, WebP · ≤ 1 MB · 80–2048 px<input required type="file" name="image" accept="image/jpeg,image/png,image/webp"/></label>
 <label><input required type="checkbox" name="consent"/> I consent to manual identity review. The image is removed from the review record after a decision or after 7 days pending review.</label>
 <Btn type="submit" disabled={busy}>{tr("Submit privately","যাচাইয়ের জন্য জমা দিন")}</Btn></form>}
 </section>
}
function ManualThread({admin,id,order,role}){
 const [data,set]=R.useState({messages:[],files:[],typing:[]}),[error,fail]=R.useState(""),[busy,lock]=R.useState(false)
 const [proof,mark]=R.useState(false),[file,pick]=R.useState(null),[preview,view]=R.useState(null)
 const picker=R.useRef(),box=R.useRef(),form=R.useRef(),dialog=R.useRef(),pending=R.useRef(false),seen=R.useRef(0),typed=R.useRef(0)
 const args={agent_id:id,order_id:order.id}
 const closed=[data.status,order.status].some(s=>["completed","cancelled"].includes(s))
 const canProve=!admin&&!order.seller&&(data.status||order.status)!=="requested"
 function visible(){
  const el=box.current
  if(!el||!el.getClientRects().length||document.hidden||!document.hasFocus())return false
  const rect=el.getBoundingClientRect()
  return rect.bottom>0&&rect.bottom<=innerHeight&&el.scrollHeight-el.clientHeight-el.scrollTop<32
 }
 async function sync(send=false){
  if(pending.current){
   if(!send||busy)return
   lock(true)
   while(pending.current)await new Promise(resolve=>setTimeout(resolve,100))
   if(!form.current){lock(false);return}
  }
  if(!send&&(!box.current?.getClientRects().length||document.hidden))return
  pending.current=true
  try{
   if(visible())seen.current=Number(box.current.dataset.last||0)
   const payload={...args,action:send?"message":"thread",seen:seen.current}
   if(send){
    lock(true);fail("")
    payload.body=form.current.elements.body.value.trim()
    if(!payload.body&&!file)throw Error("Write a message or attach a file.")
    if(proof&&!file)throw Error("Choose a payment screenshot or PDF.")
    if(file){
     const encoded=await new Promise((ok,no)=>{const reader=new FileReader();reader.onload=()=>ok(reader.result.split(",")[1]);reader.onerror=()=>no(Error("Unable to read file."));reader.readAsDataURL(file)})
     payload[file.type==="application/pdf"?"pdf":"image"]=encoded
     payload.proof=proof
    }
   }else payload.typing=Date.now()-typed.current<6500
   const result=await api(admin,"/manual",payload)
   if(!box.current)return
   const follow=send||!box.current||box.current.scrollHeight-box.current.clientHeight-box.current.scrollTop<32
   set(result)
   if(send){form.current?.reset();pick(null);mark(false);typed.current=0}
   if(follow)requestAnimationFrame(()=>{if(box.current)box.current.scrollTop=box.current.scrollHeight})
  }catch(e){fail(e.message||"Could not update chat.")}finally{if(send)lock(false);pending.current=false}
 }
 R.useEffect(()=>{sync();const timer=setInterval(()=>sync(),6000);return ()=>clearInterval(timer)},[])
 R.useEffect(()=>{if(preview){dialog.current?.showModal();return ()=>URL.revokeObjectURL(preview.url)}},[preview])
 async function fetchFile(m){
  try{
   fail("")
   const result=await api(admin,"/manual",{...args,action:"attachment",message_id:m.id})
   const image=result.type==="jpg"
   const url=URL.createObjectURL(new Blob([Uint8Array.from(atob(result.content),c=>c.charCodeAt(0))],{type:image?"image/jpeg":"application/octet-stream"}))
   view({url,image,name:"AG-"+order.id+"-"+m.id+(image?".jpg":".pdf")})
  }catch(e){fail(e.message||"Unable to load attachment.")}
 }
 function fileButton(m){
  return <Btn key={m.id} className="mc-file" onClick={()=>fetchFile(m)}>{Number(m.is_proof)?"Payment proof":"Attachment"} · {m.attachment_type==="pdf"?"PDF":"Photo"} #{m.id}</Btn>
 }
 return <section className="ad-thread ad-stack mc-panel" aria-label="Order chat">
 <div className="agent-line"><strong>Order chat · AG-{order.id}</strong><small>{closed?"Read only":"Private order"}</small></div>
 {!!data.files.length&&<details className="mc-files" open={admin&&order.status==="disputed"||undefined}><summary>Files & evidence ({data.files.length})</summary>{data.files.map(fileButton)}</details>}
 <div ref={box} className="ad-chat mc-log" role="log" data-last={data.messages.at(-1)?.id}>
 {!data.messages.length&&<small>Ask about this order. Do not share passwords, PINs, OTPs or ID documents.</small>}
 {data.messages.map(m=><p key={m.id} data-self={m.role===role}><b>{m.role===role?"You":m.role}</b>{m.body&&<LocalText body={m.body}/>}{m.attachment_type&&fileButton(m)}<small>{m.created_at}{m.role===role&&(m.seen?" · Seen":" · Sent")}</small></p>)}
 </div>
 <small role="status">{!closed&&data.typing.length?data.typing.join(", ")+" typing…":""}</small>
 {error&&<p role="alert">{error}</p>}
 {!closed&&<form ref={form} onSubmit={e=>{e.preventDefault();sync(true)}}>
 <textarea className="aa-input" name="body" aria-label="Message" placeholder="Write a message…" maxLength={800} disabled={busy} onChange={e=>{typed.current=e.target.value.trim()?Date.now():0}}/>
 <OrderReplies busy={busy}/>
 <div className="mc-tools">
 <label className="mc-picker">{file?"Replace file":"Attach file"}<input ref={picker} type="file" disabled={busy} accept="image/jpeg,image/png,image/webp,application/pdf" onChange={e=>{
 const f=e.target.files[0];e.target.value="";if(!f)return
 if(f.size>1048576||!f.size||!["image/jpeg","image/png","image/webp","application/pdf"].includes(f.type)){pick(null);return fail("Choose a JPG, PNG, WebP or PDF up to 1 MB.")}
 pick(f);fail("")
 }}/></label>
 {canProve&&<Btn className="mc-proof" aria-pressed={proof} disabled={busy} onClick={()=>{mark(!proof);if(!proof&&!file)picker.current?.click()}}>{proof?"✓ Payment proof":"Payment proof"}</Btn>}
 <Btn className="mc-send" type="submit" disabled={busy}>{busy?"Sending…":"Send"}</Btn></div>
 {file&&<div className="agent-line selected-file"><small role="status">{file.name} · {Math.ceil(file.size/1024)} KB</small><Btn disabled={busy} onClick={()=>pick(null)}>Remove</Btn></div>}
 <small>{proof?"Attach your receipt. Use “I paid” separately to record payment.":"JPG, PNG, WebP or PDF · 1 MB max. Images 80–2048 px."}</small>
 </form>}
 {preview&&<dialog ref={dialog} className="mc-dialog" aria-label="Attachment preview" onClose={()=>view(null)}>
 <div className="agent-line"><strong>{preview.name}</strong><Btn onClick={()=>dialog.current.close()}>Close</Btn></div>
 {preview.image?<img src={preview.url} alt="Order attachment"/>:<p>PDF attachment. Download only if you trust the sender.</p>}
 <a href={preview.url} download={preview.name}>Download {preview.image?"photo":"PDF"}</a></dialog>}
 </section>
}
function ManualOrders({id,role,queue="",initialSide="buy",initialAmount=""}){
 const [review,confirmQuote]=R.useState(""),[direction,setDirection]=R.useState(initialSide)
 const admin=role==="admin",agent=role==="agent"
 const [data,set]=R.useState(),[error,fail]=R.useState(""),[busy,lock]=R.useState(false),[amount,update]=R.useState(initialAmount),[chat,open]=R.useState(0)
 const pin=R.useRef(),seq=R.useRef(0),requestId=R.useRef()
 async function load(page=1){
  const n=++seq.current
  try{const d=await api(admin,"/manual?agent_id="+id+"&queue="+encodeURIComponent(queue)+"&page="+page);if(n===seq.current){set(d);fail("")}}
  catch(e){if(n===seq.current)fail(e.message)}
 }
 R.useEffect(()=>{load()},[id])
 const panel=R.useRef()
 R.useEffect(()=>{
  const page=data?.orders.current_page
  if(!page)return
  const timer=setInterval(()=>{if(document.hidden||!panel.current?.getClientRects().length||busy)return
   const n=seq.current
   api(admin,"/manual?agent_id="+id+"&queue="+encodeURIComponent(queue)+"&page="+page).then(d=>{if(seq.current===n)set(d)}).catch(()=>{})
  },20000)
  return ()=>clearInterval(timer)
 },[id,data?.orders.current_page,busy])
 async function act(action,o,extra={}){
  if(busy)return
  if(!admin&&!pin.current?.value){pin.current?.focus();return fail("Enter your wallet PIN for this action.")}
  if(admin&&["cancel","release"].includes(action)){extra.reason=prompt("Resolution reason (5–180 characters)");if(!extra.reason)return}
  if(action==="dispute"){
   extra.reason=prompt("Describe the issue (5–300 characters). Add evidence in the order chat. Never include a PIN or password.")?.trim()
   if(!extra.reason)return
   if(extra.reason.length<5||extra.reason.length>300)return fail("Use 5–300 characters for the dispute.")
  }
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
 const quoteKey=[id,direction,amount,price,data.currency,data.rate,data.methods].join("|")
 return <section ref={panel} className="ad-stack ad-manual">
 <div className="agent-line"><strong>{data.business} · Manual BAC orders</strong><Btn disabled={busy} onClick={()=>load(data.orders.current_page)}>Refresh</Btn></div>
 {data.stats&&<><div className="agent-line"><strong>Commission overview · All completed orders</strong><Btn onClick={()=>printReport("Commission · "+data.business,Object.entries(data.stats).map(([key,value])=>key+" · "+value+" BAC"),false)}>Print / PDF</Btn></div><div className="agent-metrics">{Object.entries(data.stats).map(([k,v])=><div key={k}>{k}<strong>{v} BAC</strong></div>)}</div></>}
 {!admin&&<label>Wallet PIN · required for each transaction<input ref={pin} className="aa-input" type="password" inputMode="numeric" autoComplete="off"/></label>}
 {data.enabled&&<><small>{data.methods?data.methods+" · ":""}{price?"1 "+data.currency+" = "+data.rate+" BAC":"Rate unavailable"}</small>
 <form onSubmit={e=>{e.preventDefault();if(review!==quoteKey){confirmQuote(quoteKey);return}confirmQuote("");requestId.current??=crypto.randomUUID();act("reserve",null,{...fields(e.currentTarget),price,request_id:requestId.current})}} onChange={()=>{requestId.current=null;confirmQuote("")}}>
 <label>Direction<select className="aa-input" name="side" value={direction} onChange={e=>setDirection(e.target.value)}>{data.canBuy&&<option value="buy">Buy BAC</option>}{data.canSell&&<option value="sell">Sell BAC</option>}</select></label>
 <label>Amount in BAC<input name="amount" value={amount} onChange={e=>update(e.target.value)} className="aa-input" type="number" min="1" max="400000" required/></label>
 {review===quoteKey&&<div className="ad-notice"><strong>{direction==="buy"?"Buy":"Sell"} {amount} BAC · {price} {data.currency}</strong><p>Platform fee · 0 BAC. Payment provider fees may apply.</p><small>{data.methods} · Check the payment details in this order. {direction==="buy"?"Verify the recipient before paying.":"Check your account for cleared funds before releasing BAC."}</small></div>}
 <Btn type="submit" disabled={busy||!(price>0)||!(direction==="buy"?data.canBuy:data.canSell)}>{review===quoteKey?"Confirm":"Review"} · {price} {data.currency}</Btn></form></>}
 {error&&<p role="alert">{error}</p>}
 {!data.orders.total&&<small>No manual orders yet.</small>}
 <OrderChanges rows={data.orders.data}/>
 {!!data.orders.data.length&&<ManualExport orders={data.orders.data}/>}
 {data.orders.data.map(o=>{
  const timed=["requested","reserved","paid"].includes(o.status)
  const overdue=timed&&Date.parse(o.expires_at)<=Date.now()
  const action=(k,l)=><Btn disabled={busy||(overdue&&k!=="dispute")} onClick={()=>act(k,o)}>{l}</Btn>
  return <article className="ad-stack ad-notice" key={o.id}>
  <div className="agent-line"><strong>AG-{o.id} · {admin?"Customer "+o.side:o.seller?"Sell":"Buy"} · {o.amount} BAC</strong><b>{o.price} {o.currency}</b></div>
  <small>{o.status} {timed&&" · Deadline "+new Date(o.expires_at).toLocaleString()} {o.payment_ref&&" · Ref "+o.payment_ref}</small>
  {timed&&<TrialClock until={o.expires_at}/>}
  {o.status==="paid"&&<strong>Payment reported · BAC held until release or review</strong>}
  {o.status==="disputed"&&<strong>Under review · BAC held. Add evidence in the order chat.</strong>}
  {o.dispute_reason&&<div style={{overflowWrap:"anywhere"}}>Case · {o.dispute_reason}</div>}
  {o.resolution_note&&<div style={{overflowWrap:"anywhere"}}>{o.status==="completed"?"Released to buyer":"Returned to seller"} · {o.resolution_note}</div>}
  <div className="mc-unread" role="status">{o.unread>0?o.unread+" unread · ":""}{o.proofs>0?o.proofs+" payment proof(s)":""}</div>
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
  <Btn aria-expanded={chat===o.id} onClick={()=>open(chat===o.id?0:o.id)}>{chat===o.id?"Close chat":o.status==="disputed"?"Chat & evidence":"Order chat"}</Btn></div>
  {["completed","cancelled"].includes(o.status)&&<Btn onClick={()=>printReport("Order #"+o.id,[data.business,o.status,"Customer side · "+o.side,o.amount+" BAC",o.price+" "+o.currency],false)}>Receipt · Print / PDF</Btn>}
  <AgentFeedback role={role} o={o} busy={busy} send={(action,extra)=>act(action,o,extra)}/>
  {chat===o.id&&<ManualThread key={o.id} admin={admin} id={id} order={o} role={role}/>}
  </article>
 })}
 <Pager list={data.orders} change={load}/></section>
}
function ManualMarket({a,expanded=false}){
 const [side,change]=R.useState("buy"),[qty,setQty]=R.useState(""),[fav,only]=R.useState(false),[note,notify]=R.useState("")
 const seed=R.useRef({})
 const path="/manual?side="+side+"&amount="+encodeURIComponent(qty)
 function pick(x,amount=""){seed.current={initialSide:side,initialAmount:amount};choose(x)}
 async function save(x,flag){
  const reason=flag==="report"?window.prompt("Describe the issue for admin without personal information")?.trim():undefined
  if(flag==="report"&&!reason)return
  try{
   await api(false,"/desk",{action:"preference",flag,reason,value:!+data.prefs[x.id]?.[flag],agent_id:x.id})
   if(flag==="blocked")choose(0)
   notify(flag==="report"?"Report recorded":"")
   set(await api(false,path))
  }catch(e){fail(e.message)}
 }

 const [query,search]=R.useState("")
 const [data,set]=R.useState(),[id,choose]=R.useState(0),[error,fail]=R.useState("")
 R.useEffect(()=>{
  let active=true
  const t=setTimeout(()=>api(false,path).then(d=>{if(active)set(d)}).catch(e=>{if(active)fail(e.message)}),250)
  return ()=>{active=false;clearTimeout(t)}
 },[path])
 R.useEffect(()=>{
  if(!data||!Object.values(data.prefs).some(p=>+p.watch&&!+p.blocked))return
  const t=setInterval(()=>{if(!document.hidden)api(false,path).then(set).catch(()=>{})},30000)
  return ()=>clearInterval(t)
 },[data,path])
 const offers=(data?.offers||[]).filter(x=>+x[side==="buy"?"can_sell":"can_buy"]&&x.order_cap>=Number(qty)&&(!fav||+data.prefs[x.id]?.favorite)&&[x.business,x.language,x.methods].join(" ").toLowerCase().includes(query.trim().toLowerCase()))
 return <details className="agent-box" open={expanded||undefined}><summary>{a?"Agent dashboard · Manual BAC trading":"Manual BAC trading"}</summary><div className="agent-content">
 {error&&<p role="alert">{error}</p>}
 {a&&<Btn onClick={()=>choose(a.id)}>My agent desk</Btn>}
 {data&&<>
 <div className="c-tabs">{["buy","sell"].map(v=><Btn key={v} aria-pressed={side===v} onClick={()=>{change(v);choose(0)}}>{v==="buy"?"Buy BAC":"Sell BAC"}</Btn>)}</div>
 <div role="status">{note}{data.offers.filter(x=>x.online&&+data.prefs[x.id]?.watch&&!+data.prefs[x.id]?.blocked).map(x=><span key={x.id}> · {x.business} online</span>)}</div>
 <label>Amount · BAC<input type="number" min="1" value={qty} onChange={e=>setQty(e.target.value)} className="aa-input"/></label>
 <label><input type="checkbox" checked={fav} onChange={()=>only(!fav)}/> Favorites</label>
 <label>Find an agent<input className="aa-input" type="search" placeholder="Name, language or payment method" value={query} onChange={e=>search(e.target.value)}/></label>
 <AgentRanks cards={offers} prefs={data.prefs}/>
 <div className="manual-offers">{offers.map(x=>+data.prefs[x.id]?.blocked?<Btn key={x.id} onClick={()=>save(x,"blocked")}>Unblock {x.business}</Btn>:<article key={x.id} className="ad-card"><Btn disabled={!x.online} aria-pressed={x.id===id} onClick={()=>pick(x.id,qty)}>
 <NavGlyph tab="market"/><span>{x.avatar&&<img alt="" width="40" height="40" loading="lazy" src={x.avatar} onError={e=>e.currentTarget.hidden=true}/>}<strong>{x.business} · AG-{x.id}</strong><small>{x.online?"Available":"Away"} · {x.opens===x.closes?"All day":x.opens+" – "+x.closes} · {x.work_zone} · Max {x.order_cap} BAC</small><small>{x.public_bio}</small><small>{[x.language,x.methods].filter(Boolean).join(" · ")}</small></span>→</Btn><AgentStars x={x}/><div className="c-tools">{["favorite","watch","blocked","report"].map((flag,i)=><Btn key={flag} aria-pressed={!!+data.prefs[x.id]?.[flag]} onClick={()=>save(x,flag)}>{["★ Save","Online alert","Block","Report"][i]}</Btn>)}
 {x.online&&data.recent[x.id]?.side===side&&<Btn onClick={()=>pick(x.id,data.recent[x.id].amount)}>Repeat · {data.recent[x.id].amount} BAC</Btn>}</div></article>)}</div>
 {!offers.length&&<p role="status">No matching agents. Try another search.</p>}</>}
 {data?.history.map(n=><Btn key={n} onClick={()=>pick(n)}>Order history · Agent #{n}</Btn>)}

 {id>0&&<ManualOrders {...seed.current} key={[id,seed.current.initialSide,seed.current.initialAmount].join("-")} id={id} role={a?.id===id?"agent":"customer"}/>}</div></details>
}
