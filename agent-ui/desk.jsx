const api=async(admin,path,body)=>{
 const options=body?{method:"POST",body:JSON.stringify(body)}:{}
 if(admin&&body)options.idempotencyKey=key()
 const res=await request((admin?"/api/v3/wallet/agents":"/api/v2/wallet/agent")+path,options)
 return res.data??res
}
const fields=form=>Object.fromEntries(new FormData(form))
const Btn=({children,...props})=><button type="button" className="aa-btn aa-btn--outline" {...props}>{children}</button>
function Pager({list,change}){
 return list?.last_page>1?<div className="agent-line"><Btn disabled={!list.prev_page_url} onClick={()=>change(list.current_page-1)}>←</Btn>{list.current_page} / {list.last_page}<Btn disabled={!list.next_page_url} onClick={()=>change(list.current_page+1)}>→</Btn></div>:null
}
function OrderAlerts({rows}){
 const last=R.useRef(new Map())
 const [notice,setNotice]=R.useState("")
 R.useEffect(()=>{
  const changes=[]
  for(const row of rows){
   const prev=last.current.get(row.id)
   if(!prev)continue
   if(prev.status!==row.status)changes.push("#"+row.id+" · "+row.status)
   if(+row.unread>+prev.unread)changes.push("#"+row.id+" · "+row.unread+" unread")
  }
  last.current=new Map(rows.map(row=>[row.id,row]))
  if(changes.length)setNotice(changes.join(" / "))
 },[rows])
 return <div role="status">{notice&&<div className="agent-line"><strong>{notice}</strong><Btn onClick={()=>setNotice("")}>Dismiss</Btn></div>}</div>
}
function Desk({initialOrder=0,initialAmount="",quote,initialSide="buy",admin=false,customer=false,id,bn=false,refresh,tab="",queue="",applicationStatus=""}){
 const [data,set]=R.useState(null),[error,fail]=R.useState(""),[busy,lock]=R.useState(false),[page,go]=R.useState(1),[oid,select]=R.useState(initialOrder)
 const tr=(en,bd)=>bn?bd:en
 const dashboard=!!tab&&tab!=="account"
 const showOrders=tab!=="account"&&tab!=="home"
 const [autoLang,setLang]=R.useState("")
 const logRef=R.useRef(null)
 const typed=R.useRef(0),seq=R.useRef(0),pin=R.useRef()
 const [qty,setQty]=R.useState(initialAmount),[direction,setDirection]=R.useState(initialSide),[review,reviewing]=R.useState(false)
 async function load(){
  const n=++seq.current
  const log=logRef.current, bottom=log?.getBoundingClientRect().bottom
  const viewed=log&&bottom>0&&bottom<=innerHeight&&log.scrollHeight-log.clientHeight-log.scrollTop<24&&document.hasFocus()&&!document.hidden
  try{const d=await api(admin,"/desk?queue="+encodeURIComponent(queue)+"&tab="+encodeURIComponent(tab)+"&delivered="+(log?.dataset.last||0)+"&viewing="+Number(!!viewed)+"&through="+(viewed?log.dataset.last||0:0)+"&agent_id="+id+"&page="+page+(oid?"&order_id="+oid:""))
   if(n===seq.current){set(d);fail(previous=>previous.startsWith("Refresh failed")?"":previous)}
  }catch(e){if(n===seq.current){fail("Refresh failed · "+e.message)}}
 }
 R.useEffect(()=>{
  load()
  const timer=setInterval(()=>{if(!document.hidden)load()},oid?2500:8000)
  return ()=>{seq.current++;clearInterval(timer)}
 },[id,page,oid])
 async function submitAge(e){
  e.preventDefault()
  const body=fields(e.currentTarget)
  lock(true);fail("")
  try{
   await request("/api/v2/users/me/kyc",{method:"POST",body:JSON.stringify(body)})
   await load()
  }catch(err){fail(err.message||"Submission failed")}finally{lock(false)}
 }
 async function send(action,extra={},form){
  if(busy)return
  lock(true);fail("")
  try{
   if(data?.pinRequired&&["create","release","requestSettlement"].includes(action)){
    extra.walletPin=pin.current?.value||""
    if(action==="requestSettlement"&&!extra.walletPin.trim()) {pin.current?.focus();fail(tr("Enter your wallet PIN.","ওয়ালেট PIN দিন।"));return}
    if(pin.current)pin.current.value=""
   }
   const res=await api(admin,"/desk",{...extra,agent_id:id,order_id:oid||null,action})
   form?.reset()
   if(res.id){set(null);go(1);select(res.id)}
   else await load()
   if(customer&&refresh)refresh()
  }catch(e){fail(e.message||"Please retry")}finally{lock(false)}
 }
 const live=useAgentRelay(data?.channel,load)
 async function postMessage(e){
  e.preventDefault()
  const form=e.currentTarget,body=fields(form),file=body.file
  delete body.file
  if(!body.body?.trim())return fail(tr("Enter a message.","বার্তা লিখুন।"))
  if(file?.size){
   if(!form.querySelector(".chat-file img")?.naturalWidth)return fail(tr("Wait for a valid preview.","ছবির প্রিভিউয়ের জন্য অপেক্ষা করুন।"))
   if(file.size>1048576)return fail("Maximum image size is 1 MB.")
   try{
    const reader=new FileReader()
    body.image=await new Promise((resolve,reject)=>{reader.onload=()=>resolve(reader.result.split(",")[1]);reader.onerror=reject;reader.readAsDataURL(file)})
   }catch{return fail("Image cannot be read.")}
  }
  send("message",body,form)
 }
 const orders=tab==="account"?null:data?.orders,o=data?.selected?.id===oid?data.selected:null,inc=data?.income
 const payer=o&&customer===(o.side==="buy")
 const action=(k,label,reason=false)=><Btn data-action={k} disabled={busy} onClick={()=>{
  const note=reason?prompt("Reason visible to both parties"):null
  if(reason&&!note)return
  if(confirm(label+" · #"+oid+"?"))send(k,reason?{reason:note}:{})
 }}>{label}</Btn>
 function download(){
  const csv=["ID,Side,Test BAC,Status,Commission BAC,Settled",...orders.data.map(x=>[x.id,x.side,x.amount,x.status,x.status==="completed"?x.commission_units/10000:0,!!x.settled_at].join(","))].join("\n")
  const a=document.createElement("a");a.href=URL.createObjectURL(new Blob([csv],{type:"text/csv"}));a.download="trial-orders-"+page+".csv";a.click();setTimeout(()=>URL.revokeObjectURL(a.href),2000)
 }
 return <div className="ad-stack">
 {error&&<p role="alert">{error}</p>}
 {!dashboard&&data?.security&&<details className="account-check-panel" open={tab!=="account"||applicationStatus!=="sandbox"}>
 <summary>{tr("Account security","অ্যাকাউন্ট সুরক্ষা")}</summary><section className="ad-stack">
 <div className="agent-checks">{[["email",tr("Email","ইমেইল")],["phone",tr("Phone","ফোন")],["twoFactor","2FA"],["walletPin","Wallet PIN"],["country",tr("Country","দেশ")]].map(([k,label])=><span key={k} data-check={data.security[k]?"ready":"missing"}>{data.security[k]?"✓":"○"} {label}</span>)}<span>KYC · {data.security.kyc}</span></div>
 {!data.accessReady&&<small>{tr("Access requires verified account details, an active PIN, 2FA and admin approval.","প্রবেশের জন্য অ্যাকাউন্ট যাচাই, সক্রিয় PIN, 2FA ও অ্যাডমিন অনুমোদন দরকার।")}</small>}
 {["none","rejected"].includes(data.security.kyc)&&<form onSubmit={submitAge}>
 <label>{tr("Date of birth · 18+","জন্মতারিখ · ১৮+")}<input name="dateOfBirth" className="aa-input" required type="date"/></label>
 <Btn type="submit" disabled={busy}>{tr("Submit for age review","বয়স যাচাইয়ের জন্য পাঠান")}</Btn></form>}
 {!["sandbox","suspended","frozen","rejected"].includes(applicationStatus)&&["pending","approved"].includes(data.security.kyc)&&<Identity bn={bn} id={id} status={data.security.identity} refresh={load}/>}
 <details><summary>{tr("Recent sign-ins","সাম্প্রতিক লগইন")}</summary>
 {data.logins.length===0&&<small>{tr("No sign-in history","লগইন ইতিহাস নেই")}</small>}
 {data.logins.map((l,i)=><p key={i}>{l.created_at} · {[l.browser,l.os,l.country].filter(Boolean).join(" · ")} · {Number(l.success)?tr("Successful","সফল"):tr("Incomplete","অসম্পূর্ণ")}</p>)}</details></section></details>}
 {dashboard&&!data&& !error&&<p role="status">Loading…</p>}
 {dashboard&&data&&!orders&&<strong>Access restricted. Check account security in Shop.</strong>}
 <div className={o&&showOrders?"ad-split":"ad-pass"}>{orders&&<>{!dashboard&&<strong className="ad-notice">{tr("Sandbox only · No real BAC or money. Never send funds.","শুধু পরীক্ষা · আসল BAC নয়। টাকা পাঠাবেন না।")}</strong>}
 <div className={dashboard&&inc&&["home","income"].includes(tab)?"ad-summary":"ad-pass"}>
 {dashboard&&inc&&["home","income"].includes(tab)&&<section className="ad-stack"><Portfolio data={data} tab={tab} bn={bn}/></section>}
 {!dashboard&&inc&&<div className="agent-metrics">{[["Available",data.stock],["Reserved",data.reserved],["Disputed",data.disputes],["Volume",inc.volume||0],["Commission",inc.units/10000],["Unsettled",inc.unpaid/10000]].map(([k,v])=><div key={k}>{k}<strong>{v}</strong></div>)}</div>}
 {inc&&data.periods&&(!dashboard||["income","home"].includes(tab))&&<Revenue data={data} bn={bn}/>}</div>
 {showOrders&&<div className={customer&&!oid?"ad-stack trade-workspace":"ad-stack"}>
 {data.pinRequired&&((customer&&!oid)||(o?.status==="paid"&&!payer))&&<label>Wallet PIN<input ref={pin} type="password" autoComplete="off" inputMode="numeric" className="aa-input"/></label>}
 {customer&&!oid&&<form className="trade-ticket" onChange={()=>reviewing(false)} onSubmit={e=>{e.preventDefault();const f=e.currentTarget;if(!review){reviewing(true);return}reviewing(false);send("create",{...fields(f),request_id:crypto.randomUUID()},f)}}>
 <h2>{tr("Test order","টেস্ট অর্ডার")}</h2>
 <input type="hidden" name="side" value={direction}/>
 <div className="trade-side">{(data.canSell?["buy","sell"]:["buy"]).map(side=><button type="button" key={side} disabled={busy||!(side==="buy"?data.canBuy:data.canSell)} aria-pressed={direction===side} onClick={()=>{setDirection(side);reviewing(false)}}>{side==="buy"?tr("Buy BAC","BAC কিনুন"):tr("Sell BAC","BAC বিক্রি করুন")}</button>)}</div>
 <Destination key={direction} sell={direction==="sell"} methods={data.payoutMethods} bn={bn} reset={()=>reviewing(false)}/>
 <label>{tr("Amount · Test BAC","পরিমাণ · টেস্ট BAC")}<input className="aa-input" type="number" required placeholder="0" inputMode="numeric" value={qty} onChange={e=>{setQty(e.target.value);reviewing(false)}} name="amount" min="1" max={data.cap||400000}/></label>
 {qty>0&&<div className="ad-notice" aria-live="polite"><strong>{direction==="buy"?tr("Buy","কিনুন"):tr("Sell","বিক্রি")} · {qty} BAC</strong>
 <div>{tr("Test fee","টেস্ট ফি")} · 0 BAC {quote?.rate>0&&<> · {tr("Total","মোট")} ≈ {(qty/quote.rate).toFixed(2)} {quote.currency}</>}</div>
 <small>{quote?.agents?.data.find(x=>x.id===id)?.methods} · {tr("Simulation only. Reserve test BAC, then use the order chat. Never send real funds.","শুধু পরীক্ষা। টেস্ট BAC রিজার্ভ করে অর্ডার চ্যাট ব্যবহার করুন। টাকা পাঠাবেন না।")}</small></div>}
 <Btn className="aa-btn aa-btn--primary" type="submit" disabled={busy||!(direction==="buy"?data.canBuy:data.canSell)}>{review?tr("Confirm reservation","নিশ্চিত করুন"):tr("Review order","অর্ডার দেখুন")}</Btn></form>}
 <div className={customer&&!oid?"trade-history":"ad-pass"}>
 <OrderChanges rows={orders.data}/>
 <div className="agent-line order-heading">{oid>0?<Btn onClick={()=>{set(null);select(0)}}>← {tr("Orders","অর্ডার")}</Btn>:<strong>{tab==="chat"?tr("Order chats","অর্ডার চ্যাট"):tr("Orders","অর্ডার")} · {orders.total}</strong>}
 <small className="ad-pill" data-online={live}>{live?tr("● Connected","● সংযুক্ত"):tr("Auto refresh","স্বয়ংক্রিয় আপডেট")}</small>
 {!customer&&!oid&&orders.total>0&&<Btn onClick={download}>{tr("CSV · Page","CSV · পৃষ্ঠা")} {page}</Btn>}</div>
 {!orders.total&&<div className="ad-notice desk-empty"><strong>{tab==="chat"?tr("No conversations yet","এখনও কোনো চ্যাট নেই"):tr("No orders yet","এখনও কোনো অর্ডার নেই")}</strong>
 <span>{tab==="chat"?tr("Each order has its own chat. New conversations appear here.","প্রতিটি অর্ডারের চ্যাট এখানে দেখা যাবে।"):tr("New orders appear here automatically.","নতুন অর্ডার এখানে নিজে থেকেই দেখা যাবে।")}</span></div>}
 <OrderAlerts rows={orders.data}/>
 {!oid&&orders.data.map(x=><Btn key={x.id} className="ad-order" onClick={()=>{set(null);select(x.id)}}>
 <span>#{x.id} · {customer?(x.side==="buy"?tr("Buy","ক্রয়"):tr("Sell","বিক্রয়")):x.side}{+x.unread>0&&<b className="order-new">{x.unread} {tr("new","নতুন")}</b>}</span>
 <strong>{tab==="chat"?(x.last_chat||tr("Start chat","চ্যাট শুরু করুন")):tab==="income"?(x.status==="completed"?x.commission_units/10000:0)+" BAC":x.amount+" BAC"}</strong>
 <span data-state={x.status}>{x.settled_at?tr("Credited","জমা হয়েছে"):tab==="income"&&x.status==="completed"&&x.commission_units>0&&!x.requested_at?tr("Requestable","আবেদনযোগ্য"):x.status}{x.requested_at&&!x.settled_at?" · "+tr("Requested","অনুরোধ করা হয়েছে"):""} →</span></Btn>)}
 {!oid&&<Pager list={orders} change={p=>{select(0);go(p)}}/>}
 </div>
 {o&&<div className="ad-stack" key={"order-"+oid}><div className="order-strip"><strong>#{oid}</strong><span data-state={o.status}>{o.status}</span><b>{o.amount} BAC</b></div>
 {o.trial_method&&<small>{o.trial_method} · {tr("Simulation only","শুধু পরীক্ষা")}</small>}
 {o.status==="reserved"&&<TrialClock until={o.expires_at}/>}
 <Proof key={"proof-"+oid} o={o} send={send} busy={busy} payer={!admin&&payer} view={()=>api(admin,"/desk",{agent_id:id,order_id:oid,action:"viewProof"})}/>
 <Btn onClick={()=>printReport("Trial receipt #"+oid,[o.created_at,o.side+" · "+o.amount+" BAC",o.status,o.resolution||""])}>Receipt · Print / PDF</Btn>
 {!customer&&!admin&&o.status==="completed"&&<section className="settlement-panel">
 <div className="agent-line"><strong>{tr("Order commission","অর্ডার কমিশন")}</strong>
 <span className="market-stock"><img width="21" height="21" src="/assets/bac-coin.webp?v=13" alt=""/>{(Number(o.commission_units||0)/10000).toLocaleString(bn?"bn-BD":"en-US",{maximumFractionDigits:4})} BAC</span></div>
 {o.settled_at?<strong className="settled">{tr("Credited","জমা হয়েছে")} · {o.settled_at}</strong>
 :o.requested_at?<span>{tr("Awaiting admin approval","অ্যাডমিন অনুমোদনের অপেক্ষায়")} · {o.requested_at}</span>
 :o.commission_units>0?<><small>{tr("Admin approval credits your test commission wallet.","অনুমোদনের পর আপনার টেস্ট কমিশন ওয়ালেটে জমা হবে।")}</small>
 {data.pinRequired&&<label>{tr("Wallet PIN","ওয়ালেট PIN")}<input ref={pin} type="password" autoComplete="off" inputMode="numeric" className="aa-input"/></label>}
 {action("requestSettlement",tr("Request settlement","কমিশনের আবেদন"))}</>:<small>{tr("No commission on this order.","এই অর্ডারে কমিশন নেই।")}</small>}
 </section>}
 {admin&&o.requested_at&&!o.settled_at&&<small>Settlement requested · {o.requested_at}</small>}
 {admin&&<Btn disabled={busy} onClick={()=>send("moderate",{locked:!Number(o.chat_locked)})}>{Number(o.chat_locked)?"Reopen chat":"Pause chat"}</Btn>}
 {Number(o.chat_locked)>0&&<strong>Messaging paused by support</strong>}
 {o.resolution&&<p className="order-resolution">{o.resolution}</p>}
 {!admin&&["reserved","paid"].includes(o.status)&&<OrderDispute key={"dispute-"+oid} id={oid} tr={tr} busy={busy} send={send}/>}
 <div className="ad-actions">
 {!admin&&o.status==="reserved"&&payer&&Date.parse(o.expires_at)>Date.now()&&action("paid","Simulate payment")}
 {!admin&&o.status==="reserved"&&(payer||Date.parse(o.expires_at)<=Date.now())&&action("cancel","Cancel reservation")}
 {!admin&&o.status==="paid"&&!payer&&action("release","Confirm receipt & release")}
 {admin&&["reserved","paid"].includes(o.status)&&action("dispute","Open dispute",true)}
 {admin&&o.status==="disputed"&&<>{action("release","Release",true)}{action("cancel","Refund",true)}</>}
 {admin&&o.status==="completed"&&o.requested_at&&!o.settled_at&&action("settle","Mark commission settled")}
 <AgentFeedback bn={bn} o={o} busy={busy} send={send} role={admin?"admin":customer?"customer":"agent"}/>
 </div></div>}
 </div>}</>}
 {(!dashboard||!!o)&&data?.messages&&<div id={tab==="account"?"application-chat":undefined} className="ad-stack ad-thread" key={oid}><strong>{oid?tr("Order chat #","অর্ডার চ্যাট #")+oid:tr("Application messages","আবেদনের বার্তা")}</strong>
 <TranslationOptions value={autoLang} change={setLang}/>
 <ChatLog logRef={logRef} key={oid} last={data.messages.at(-1)?.id}>{!data.messages.length&&<small>{tr("No messages yet","এখনও কোনো বার্তা নেই")}</small>}{data.messages.map(m=><p key={m.id} data-self={m.role===(admin?"admin":customer?"customer":"agent")}><span className="msg-meta"><b>{Number(m.private)?"Private note":m.role===(admin?"admin":customer?"customer":"agent")?tr("You","আপনি"):m.role}</b></span>{m.body&&<LocalText body={m.body} auto={m.role===(admin?"admin":customer?"customer":"agent")?"":autoLang}/>}{!!Number(m.attached)&&<ChatImage view={()=>api(admin,"/desk",{agent_id:id,order_id:oid,action:"viewImage",message_id:m.id})}/>}<ChatStamp m={m} mine={m.role===(admin?"admin":customer?"customer":"agent")} bn={bn}/></p>)}</ChatLog>
 {data.typing&&<small role="status">Typing…</small>}
 {(admin||!Number(o?.chat_locked))&&<form className="chat-compose" onSubmit={postMessage}>
 <label>{tr("Message · Never share OTP or PIN","বার্তা · OTP বা PIN দেবেন না")}<textarea onChange={()=>{if(oid&&!admin&&Date.now()-typed.current>9000){typed.current=Date.now();api(false,"/desk",{agent_id:id,order_id:oid,action:"typing"}).catch(()=>{})}}} placeholder={tr("Write a message…","বার্তা লিখুন…")} className="aa-input" name="body" required maxLength="1000"/></label>
 <OrderReplies bn={bn} busy={busy}/>
 {oid>0&&<ChatAttachment bn={bn}/>}
 {admin&&<label><input type="checkbox" name="private" value="1"/>Private note</label>}
 <Btn type="submit" className="aa-btn aa-btn--primary" disabled={busy}><SendLabel busy={busy} bn={bn}/></Btn></form>}</div>}</div>
 </div>
}

function ChatImage({view}){
 const [src,set]=R.useState(""),[err,fail]=R.useState(false)
 return <span><Btn onClick={async()=>{try{set(src?"":(await view()).image)}catch{fail(true)}}}>{src?"Hide":"View image"}</Btn>{err&&"Image unavailable"}{src&&<img alt="Order attachment" style={{display:"block",maxWidth:"100%",maxHeight:360}} src={"data:image/jpeg;base64,"+src}/>}</span>
}

function ChatLog({last,children,logRef:box}){
 const follow=R.useRef(true)
 R.useLayoutEffect(()=>{if(follow.current)box.current.scrollTop=box.current.scrollHeight},[last])
 return <div ref={box} data-last={last} role="log" tabIndex={0} className="ad-chat" onScroll={({currentTarget:t})=>{follow.current=t.scrollHeight-t.scrollTop-t.clientHeight<48}}>{children}</div>
}

function ChatAttachment({bn}){
 const field=R.useRef(null)
 const [preview,set]=R.useState(""),[error,fail]=R.useState("")
 const tr=(en,bd)=>bn?bd:en
 function clear(){
  if(field.current)field.current.value=""
  set("");fail("")
 }
 R.useEffect(()=>{
  const form=field.current.form
  form.addEventListener("reset",clear)
  return ()=>form.removeEventListener("reset",clear)
 },[])
 R.useEffect(()=>()=>{if(preview)URL.revokeObjectURL(preview)},[preview])
 function pick(e){
  const file=e.target.files[0]
  set("");fail("")
  if(!file)return
  if(!["image/jpeg","image/webp","image/png"].includes(file.type)||!file.size||file.size>1048576){
   e.target.value=""
   fail(tr("Choose a JPG, PNG or WebP up to 1 MB.","১ এমবি পর্যন্ত JPG, PNG বা WebP বাছুন।"))
   return
  }
  set(URL.createObjectURL(file))
 }
 return <div className="chat-file">
 <label className="attach-control">{tr("Attach image","ছবি যুক্ত করুন")} · JPG, PNG, WebP · 1 MB
 <input ref={field} type="file" name="file" accept="image/png,image/jpeg,image/webp" onChange={pick}/></label>
 {preview&&<div className="agent-line"><img src={preview} onLoad={e=>{const img=e.currentTarget;if(Math.min(img.naturalWidth,img.naturalHeight)<80||Math.max(img.naturalWidth,img.naturalHeight)>2048){clear();fail(tr("Each side must be 80–2048 pixels.","প্রতি পাশ ৮০–২০৪৮ পিক্সেল হতে হবে।"))}}} alt={tr("Attachment preview","ছবির প্রিভিউ")} onError={()=>{clear();fail(tr("Invalid image","ছবিটি সঠিক নয়"))}}/><small role="status">{Math.ceil((field.current?.files[0]?.size||0)/1024)} KB</small><Btn onClick={clear}>{tr("Remove","সরান")}</Btn></div>}
 {error&&<small role="alert">{error}</small>}
 </div>
}


function OrderDispute({id,tr,busy,send,manual=false}){
 const min=manual?5:4,max=manual?300:200
 const key="case-"+id
 const [reason,setReason]=R.useState("")
 const box=R.useRef(null)
 const count=reason.trim().length
 return <details ref={box} className="order-dispute">
  <summary>{tr("Open dispute","অভিযোগ করুন")} · #{id}</summary>
  <form onSubmit={event=>{
   event.preventDefault()
   if(!busy&&count>=min&&(manual||confirm(tr("Submit dispute for order","এই অর্ডারে অভিযোগ জমা দেবেন")+" #"+id+"?")))send("dispute",{reason:reason.trim()})
  }}>
   <label htmlFor={key}>{tr("What went wrong?","কী সমস্যা হয়েছে?")}</label>
   <small id={key+"-note"}>{tr("Both parties can read this. Never include passwords, PINs or OTPs.","উভয় পক্ষই দেখতে পারবেন। পাসওয়ার্ড, PIN বা OTP লিখবেন না।")}</small>
   <small>{tr("BAC stays locked during review. Add evidence in order chat.","পর্যালোচনার সময় BAC লক থাকবে। অর্ডার চ্যাটে প্রমাণ দিন।")}</small>
   <textarea id={key} rows="3" required minLength={min} maxLength={max} aria-describedby={key+"-note "+key+"-size"} disabled={busy} value={reason} onChange={e=>setReason(e.target.value)}/>
   <small id={key+"-size"}>{manual?"Minimum 5 characters":tr("Minimum 4 characters","অন্তত ৪ অক্ষর")} · {reason.length}/{max}</small>
   <div className="ad-actions"><button type="button" disabled={busy} onClick={()=>{setReason("");box.current.open=false;box.current.querySelector("summary").focus()}}>{tr("Cancel","বাতিল")}</button>
   <button type="submit" disabled={busy||count<min}>{tr("Submit dispute","জমা দিন")}</button></div>
  </form>
 </details>
}

const orderPhrases=[
 ["Hello, are you available?","হ্যালো, আপনি কি এখন আছেন?"],
 ["Please confirm the payment method.","পেমেন্টের মাধ্যম নিশ্চিত করুন।"],
 ["Please check your account.","আপনার অ্যাকাউন্ট চেক করুন।"],
 ["Please attach the receipt here.","এখানে রসিদ সংযুক্ত করুন।"],
 ["I need help with this order.","এই অর্ডারে সাহায্য দরকার।"]
]
function OrderReplies({bn=false,busy}){
 return <details style={{gridColumn:"1/-1"}}><summary style={{cursor:"pointer",paddingBlock:12}}>{bn?"দ্রুত উত্তর":"Quick replies · EN / বাংলা"}</summary>
 {orderPhrases.map(pair=><div key={pair[0]} className="ad-actions">{pair.map(text=><Btn key={text} disabled={busy} onClick={e=>{
  const field=e.currentTarget.form.elements.body
  field.setRangeText(text,field.selectionStart,field.selectionEnd,"end")
  field.dispatchEvent(new Event("input",{bubbles:true}))
  field.focus()
 }}>{text}</Btn>)}</div>)}</details>
}
function TranslationOptions({value,change}){
 return <label className="agent-line"><small>Auto-translate · English / বাংলা</small>
 <select className="aa-input" style={{width:"auto",minHeight:44}} value={value} onChange={e=>change(e.target.value)}>
 <option value="">Off</option><option value="en">English</option><option value="bn">বাংলা</option></select>
 {value&&<small>On device · Quick replies work without a language model. Other messages require browser translation support.</small>}</label>
}
const translators=new Map()
async function localTranslation(body,from,to,automatic){
 const opts={sourceLanguage:from,targetLanguage:to}
 if(!window.Translator)return ""
 if(!translators.has(to)){
  if(automatic&&await window.Translator.availability(opts)!=="available")return ""
  if(!translators.has(to))translators.set(to,window.Translator.create(opts).catch(e=>{translators.delete(to);throw e}))
 }
 return (await translators.get(to)).translate(body)
}
function LocalText({body,auto}){

 const [result,set]=R.useState(""),[pending,lock]=R.useState(false)
 const pair=orderPhrases.find(p=>p.includes(body))
 const bangla=/[\u0980-\u09ff]/.test(body)
 R.useEffect(()=>{
  let valid=true
  set("")
  if(!auto||auto===(bangla?"bn":"en"))return
  if(pair)set(pair.find(t=>t!==body))
  else if(bangla||/^[\x00-\x7f]+$/.test(body))localTranslation(body,bangla?"bn":"en",auto,true).then(t=>{if(valid)set(t)}).catch(()=>{})
  return ()=>{valid=false}
 },[auto,body])
 async function translate(){
  if(result)return set("")
  if(pair)return set(pair.find(t=>t!==body))
  lock(true)
  try{set(await localTranslation(body,bangla?"bn":"en",bangla?"en":"bn",false))}
  catch{set("Translation unavailable on this device.")}
  finally{lock(false)}
 }
 return <span>{body}{(pair||window.Translator)&&<button type="button" style={{display:"block",background:"transparent",border:0,color:"inherit",textDecoration:"underline",cursor:"pointer",padding:"8px 0"}} disabled={pending} onClick={translate}>{pending?"…":result?"Hide translation":bangla?"English":"বাংলা"}</button>}{result&&<small lang={bangla?"en":"bn"}>{result}</small>}</span>
}

function ChatStamp({m,mine,bn}){
 const seen=!!(m.seen_at||m.seen)
 const stamp=String(m.created_at||"").replace("T"," ").slice(0,16)
 return <span className="chat-stamp"><time>{stamp}</time>
 {mine&&!Number(m.private)&&<span data-read={seen}><svg aria-hidden="true" width="18" height="14" viewBox="0 0 22 16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M1 8l4 4L15 2"/>{(seen||m.delivered_at)&&<path d="M9 10l2 2L21 2"/>}</svg>{seen?(bn?"দেখা হয়েছে":"Seen"):m.delivered_at?(bn?"পৌঁছেছে":"Delivered"):(bn?"পাঠানো হয়েছে":"Sent")}</span>}</span>
}
function SendLabel({busy,bn}){
 return <span className="chat-send-label">{busy?(bn?"পাঠানো হচ্ছে…":"Sending…"):(bn?"পাঠান":"Send")}<svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinejoin="round"><path d="M22 2 9 15M22 2l-7 20-6-7-7-6Z"/></svg></span>
}
