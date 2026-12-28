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
function Desk({admin=false,customer=false,id,bn=false,refresh,tab="",queue=""}){
 const [data,set]=R.useState(null),[error,fail]=R.useState(""),[busy,lock]=R.useState(false),[page,go]=R.useState(1),[oid,select]=R.useState(0)
 const tr=(en,bd)=>bn?bd:en
 const dashboard=!!tab&&tab!=="account"
 const showOrders=tab!=="account"&&tab!=="home"
 const typed=R.useRef(0),seq=R.useRef(0),pin=R.useRef()
 async function load(){
  const n=++seq.current
  try{const d=await api(admin,"/desk?queue="+encodeURIComponent(queue)+"&tab="+encodeURIComponent(tab)+"&viewing="+Number((!!oid||!dashboard)&&!document.hidden&&document.hasFocus())+"&agent_id="+id+"&page="+page+(oid?"&order_id="+oid:""))
   if(n===seq.current){set(d);fail(previous=>previous.startsWith("Refresh failed")?"":previous)}
  }catch(e){if(n===seq.current){set(null);fail("Refresh failed · "+e.message)}}
 }
 R.useEffect(()=>{
  load()
  const timer=setInterval(()=>{if(!document.hidden)load()},oid?6000:12000)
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
  if(file?.size){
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
 const action=(k,label,reason=false)=><Btn disabled={busy} onClick={()=>{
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
 {!dashboard&&data?.security&&<section className="ad-stack">
 <strong>{tr("Account security","অ্যাকাউন্ট সুরক্ষা")}</strong>
 <div className="agent-checks">{[["email",tr("Email","ইমেইল")],["phone",tr("Phone","ফোন")],["twoFactor","2FA"],["walletPin","Wallet PIN"],["country",tr("Country","দেশ")]].map(([k,label])=><span key={k}>{data.security[k]?"✓":"○"} {label}</span>)}<span>KYC · {data.security.kyc}</span></div>
 {!data.accessReady&&<small>{tr("Access requires verified account details, an active PIN, 2FA and admin approval.","প্রবেশের জন্য অ্যাকাউন্ট যাচাই, সক্রিয় PIN, 2FA ও অ্যাডমিন অনুমোদন দরকার।")}</small>}
 {["none","rejected"].includes(data.security.kyc)&&<form onSubmit={submitAge}>
 <label>{tr("Date of birth · 18+","জন্মতারিখ · ১৮+")}<input name="dateOfBirth" className="aa-input" required type="date"/></label>
 <Btn type="submit" disabled={busy}>{tr("Submit for age review","বয়স যাচাইয়ের জন্য পাঠান")}</Btn></form>}
 {["pending","approved"].includes(data.security.kyc)&&<Identity id={id} status={data.security.identity} refresh={load}/>}
 <details><summary>{tr("Recent sign-ins","সাম্প্রতিক লগইন")}</summary>
 {data.logins.length===0&&<small>{tr("No sign-in history","লগইন ইতিহাস নেই")}</small>}
 {data.logins.map((l,i)=><p key={i}>{l.created_at} · {[l.browser,l.os,l.country].filter(Boolean).join(" · ")} · {Number(l.success)?tr("Successful","সফল"):tr("Incomplete","অসম্পূর্ণ")}</p>)}</details></section>}
 {dashboard&&!data&& !error&&<p role="status">Loading…</p>}
 {dashboard&&data&&!orders&&<strong>Access restricted. Check account security in Shop.</strong>}
 <div className={o&&showOrders?"ad-split":"ad-pass"}>{orders&&<>{!dashboard&&<strong className="ad-notice">{tr("Sandbox only · No real BAC or money. Never send funds.","শুধু পরীক্ষা · আসল BAC নয়। টাকা পাঠাবেন না।")}</strong>}
 <div className={dashboard&&inc&&["home","income"].includes(tab)?"ad-summary":"ad-pass"}>
 {dashboard&&inc&&["home","income"].includes(tab)&&<section className="ad-stack"><Portfolio data={data} tab={tab} bn={bn}/></section>}
 {!dashboard&&inc&&<div className="agent-metrics">{[["Available",data.stock],["Reserved",data.reserved],["Disputed",data.disputes],["Volume",inc.volume||0],["Commission",inc.units/10000],["Unsettled",inc.unpaid/10000]].map(([k,v])=><div key={k}>{k}<strong>{v}</strong></div>)}</div>}
 {inc&&data.periods&&(!dashboard||["income","home"].includes(tab))&&<Revenue data={data} bn={bn}/>}</div>
 {showOrders&&<div className="ad-stack">
 {data.pinRequired&&((customer&&!oid)||(o?.status==="paid"&&!payer)||(!customer&&o?.status==="completed"&&!o.requested_at&&!o.settled_at))&&<label>Wallet PIN<input ref={pin} type="password" autoComplete="off" inputMode="numeric" className="aa-input"/></label>}
 {customer&&!oid&&<form onSubmit={e=>{e.preventDefault();const f=e.currentTarget;send("create",{...fields(f),request_id:crypto.randomUUID()},f)}}>
 <label>Test order<select name="side" className="aa-input"><option value="buy">Buy BAC</option><option value="sell">Sell BAC</option></select></label>
 <label>Test BAC<input className="aa-input" type="number" required name="amount" min="1" max="400000"/></label>
 <Btn type="submit" disabled={busy}>Reserve</Btn></form>}
 <div className="agent-line"><strong>{tab==="chat"?"Order chats":"Orders"} · {orders.total}</strong><small>{live?"● Connected":"Auto refresh"}</small>{!customer&&orders.total>0&&<Btn onClick={download}>CSV · {page}</Btn>}</div>
 {!orders.total&&<div className="ad-notice">{tr("No orders yet. New orders will appear here.","নতুন অর্ডার এখানে দেখা যাবে।")}</div>}
 {!oid&&orders.data.map(x=><Btn key={x.id} aria-pressed={oid===x.id} className="ad-order" onClick={()=>{set(null);select(x.id)}}><span>#{x.id} · {x.side}</span><strong>{tab==="chat"?(x.last_chat||"Start chat"):tab==="income"?x.commission_units/10000+" BAC":x.amount+" BAC"}</strong><span>{x.settled_at?"Credited":x.status}{+x.unread?" · "+x.unread+" new":""}{x.requested_at&&!x.settled_at?" · Requested":""} →</span></Btn>)}
 {!oid&&<Pager list={orders} change={p=>{select(0);go(p)}}/>}
 {oid>0&&<Btn onClick={()=>{set(null);select(0)}}>← Back</Btn>}
 {o&&<div className="ad-stack"><strong>#{oid} · {o.status} · {o.amount} BAC</strong>
 {o.status==="reserved"&&<TrialClock until={o.expires_at}/>}
 <Proof key={oid} o={o} send={send} busy={busy} payer={!admin&&payer} view={()=>api(admin,"/desk",{agent_id:id,order_id:oid,action:"viewProof"})}/>
 <Btn onClick={()=>printReport("Trial receipt #"+oid,[o.created_at,o.side+" · "+o.amount+" BAC",o.status,o.resolution||""])}>Receipt · Print / PDF</Btn>
 {!customer&&o.requested_at&&!o.settled_at&&<small>Settlement requested · {o.requested_at}</small>}
 {!customer&&!admin&&o.status==="completed"&&!o.requested_at&&!o.settled_at&&action("requestSettlement","Request settlement")}
 {admin&&<Btn disabled={busy} onClick={()=>send("moderate",{locked:!Number(o.chat_locked)})}>{Number(o.chat_locked)?"Reopen chat":"Pause chat"}</Btn>}
 {Number(o.chat_locked)>0&&<strong>Messaging paused by support</strong>}
 {o.resolution&&<p>{o.resolution}</p>}
 <div className="ad-actions">
 {!admin&&o.status==="reserved"&&payer&&Date.parse(o.expires_at)>Date.now()&&action("paid","Simulate payment")}
 {!admin&&o.status==="reserved"&&(payer||Date.parse(o.expires_at)<=Date.now())&&action("cancel","Cancel reservation")}
 {!admin&&o.status==="paid"&&!payer&&action("release","Confirm receipt & release")}
 {["reserved","paid"].includes(o.status)&&action("dispute","Open dispute",true)}
 {admin&&o.status==="disputed"&&<>{action("release","Release",true)}{action("cancel","Refund",true)}</>}
 {admin&&o.status==="completed"&&o.requested_at&&!o.settled_at&&action("settle","Mark commission settled")}
 {customer&&o.status==="completed"&&!o.rating&&[1,2,3,4,5].map(n=><Btn key={n} disabled={busy} onClick={()=>send("rate",{rating:n})}>{n} ★</Btn>)}
 </div></div>}
 </div>}</>}
 {(!dashboard||!!o)&&data?.messages&&<div className="ad-stack ad-thread" key={oid}><strong>{oid?"Order #"+oid:tr("Application messages","আবেদনের বার্তা")}</strong>
 <ChatLog key={oid} last={data.messages.at(-1)?.id}>{!data.messages.length&&<small>{tr("No messages yet","এখনও কোনো বার্তা নেই")}</small>}{data.messages.map(m=><p key={m.id} data-self={m.role===(admin?"admin":customer?"customer":"agent")}><b>{Number(m.private)?"Private note":m.role}</b> · {m.created_at}{m.seen_at?" · Seen":""}<br/>{m.body}{!!Number(m.attached)&&<ChatImage view={()=>api(admin,"/desk",{agent_id:id,order_id:oid,action:"viewImage",message_id:m.id})}/>}</p>)}</ChatLog>
 {data.typing&&<small role="status">Typing…</small>}
 {(admin||!Number(o?.chat_locked))&&<form onSubmit={postMessage}>
 <label>{tr("Message · Never share OTP or PIN","বার্তা · OTP বা PIN দেবেন না")}<textarea onChange={()=>{if(oid&&!admin&&Date.now()-typed.current>9000){typed.current=Date.now();api(false,"/desk",{agent_id:id,order_id:oid,action:"typing"}).catch(()=>{})}}} className="aa-input" name="body" required maxLength="1000"/></label>
 {oid>0&&<label>Attach image · 1 MB max<input type="file" name="file" accept="image/png,image/jpeg,image/webp"/></label>}
 {admin&&<label><input type="checkbox" name="private" value="1"/>Private note</label>}
 <Btn type="submit" disabled={busy}>{tr("Send","পাঠান")}</Btn></form>}</div>}</div>
 </div>
}

function ChatImage({view}){
 const [src,set]=R.useState(""),[err,fail]=R.useState(false)
 return <span><Btn onClick={async()=>{try{set(src?"":(await view()).image)}catch{fail(true)}}}>{src?"Hide":"View image"}</Btn>{err&&"Image unavailable"}{src&&<img alt="Order attachment" style={{display:"block",maxWidth:"100%",maxHeight:360}} src={"data:image/jpeg;base64,"+src}/>}</span>
}

function ChatLog({last,children}){
 const box=R.useRef(null),follow=R.useRef(true)
 R.useLayoutEffect(()=>{if(follow.current)box.current.scrollTop=box.current.scrollHeight},[last])
 return <div ref={box} role="log" className="ad-chat" onScroll={({currentTarget:t})=>{follow.current=t.scrollHeight-t.scrollTop-t.clientHeight<48}}>{children}</div>
}
