function TrialClock({until}){
 const [now,tick]=R.useState(Date.now)
 R.useEffect(()=>{const timer=setInterval(()=>tick(Date.now()),1000);return ()=>clearInterval(timer)},[])
 const left=Math.max(0,Math.ceil((Date.parse(until)-now)/1000))
 return <small role="timer">{left?"Time left · "+Math.floor(left/60)+":"+String(left%60).padStart(2,"0"):"Deadline reached · Refresh status"}</small>
}
function printReport(title,lines,trial=true){
 const win=window.open("","_blank")
 if(!win)return
 win.document.title=title
 const h=win.document.createElement("h1")
 h.textContent="BattleAsia · "+title
 win.document.body.style.cssText="font:16px/1.6 system-ui;color:#271949;margin:40px"
 h.style.color="#6536b3"
 win.document.body.append(h)
 for(const row of [trial?"Sandbox · No real payment or BAC transfer":"BAC marketplace · Order record",...lines]){
  const p=win.document.createElement("p");p.textContent=row;win.document.body.append(p)
 }
 win.print()
}
function Revenue({data,bn}){
 const days=Array.from({length:7},(_,i)=>{
  const day=new Date(Date.parse(data.today)+(i-6)*86400000).toISOString().slice(0,10)
  return [day,Number(data.daily[day]||0)/10000]
 })
 const tr=(en,bd)=>bn?bd:en
 const fmt=v=>v.toLocaleString(bn?"bn-BD":"en-US",{maximumFractionDigits:4})
 const totals=Object.entries(data.periods)
 const week=days.reduce((sum,[,v])=>sum+v,0)
 const max=Math.max(.0001,...days.map(([,v])=>v))
 const labels={Today:"আজ",Week:"সপ্তাহ",Month:"মাস",Year:"বছর"}
 const dateLabel=day=>new Date(day+"T00:00:00Z").toLocaleDateString(bn?"bn-BD":"en-GB",{day:"numeric",month:"short",year:"numeric",timeZone:"UTC"})
 const range=dateLabel(days[0][0])+" – "+dateLabel(days[6][0])
 function exportWeek(){
  const csv=["Date,Commission (test BAC)",...days.map(([day,v])=>day+","+v.toFixed(4))].join("\r\n")
  const link=document.createElement("a")
  link.href=URL.createObjectURL(new Blob([csv],{type:"text/csv;charset=utf-8"}))
  link.download="commission-7d-"+data.today+".csv"
  link.click()
  setTimeout(()=>URL.revokeObjectURL(link.href),2000)
 }
 return <div className="ad-stack agent-report">
 <strong className="income-heading"><NavGlyph tab="income"/>{tr("Commission · BAC","কমিশন · BAC")}</strong>
 <div className="agent-metrics">{totals.map(([k,v])=><div key={k}>{bn?labels[k]||k:k}<strong>{fmt(v/10000)}</strong></div>)}</div>
 <div className="agent-line"><strong>{tr("Last 7 days","গত ৭ দিন")}</strong><b>{fmt(week)} BAC</b></div>
 <small>{range}</small>
 {week>0?<div className="agent-chart" aria-label={range}>
 {days.map(([day,v])=><div key={day} title={day+" · "+fmt(v)+" BAC"}><div style={{height:3+70*v/max,background:"var(--accent)",borderRadius:6,opacity:v?1:.18}}/>{day.slice(8)}</div>)}</div>:<small className="income-note">{tr("No commission earned in this period.","এই সময়ে কোনো কমিশন নেই।")}</small>}
 <details><summary>{tr("Daily breakdown","দৈনিক হিসাব")}</summary>{days.map(([day,v])=><div className="agent-line" key={day}><time>{day}</time><b>{fmt(v)} BAC</b></div>)}</details>
 <div className="report-actions"><Btn onClick={exportWeek}>{tr("7-day CSV","৭ দিনের CSV")}</Btn><Btn onClick={()=>printReport("Test commission report · "+data.today,[...totals.map(([k,v])=>k+" · "+v/10000+" BAC"),...days.map(([day,v])=>day+" · "+v+" BAC")])}>{tr("Print / PDF","প্রিন্ট / PDF")}</Btn></div>
 </div>
}
function Proof({o,busy,send,view,payer}){
 const [error,fail]=R.useState(""),[image,set]=R.useState("")
 const [draft,selectProof]=R.useState("")
 const serial=R.useRef(0)
 async function preview(){
  try{fail("");set((await view()).image)}catch(e){fail(e.message)}
 }
 function upload(e){
  const file=e.target.files[0]
  if(!file)return
  const token=++serial.current
  e.target.value=""
  selectProof("")
  if(!file.size||file.size>1048576||!["image/jpeg","image/png","image/webp"].includes(file.type))return fail("Choose a JPG, PNG or WebP image up to 1 MB.")
  fail("")
  const reader=new FileReader()
  reader.onload=()=>{
   const img=new Image()
   img.onload=()=>{
    if(token!==serial.current)return
    if(Math.min(img.width,img.height)<80||Math.max(img.width,img.height)>2048)return fail("Each side must be 80–2048 pixels.")
    selectProof(reader.result)
   }
   img.onerror=()=>{if(token===serial.current)fail("Cannot open this image.")}
   img.src=reader.result
  }
  reader.onerror=()=>fail("Cannot read image.")
  reader.readAsDataURL(file)
 }
 const canUpload=payer&&["reserved","paid","disputed"].includes(o.status)
 if(!o.hasProof&&!canUpload)return null
 return <div className="proof-field">{o.hasProof?<Btn onClick={()=>image?set(""):preview()}>{image?"Hide proof":"View proof"}</Btn>:<label><strong>Test payment proof</strong><small>Use a demo receipt only. Uploading does not mark this order paid.</small><small>JPG, PNG or WebP · 80–2048 px · Up to 1 MB. Hide personal details.</small>
 <input type="file" disabled={busy} accept="image/png,image/webp,image/jpeg" onChange={upload}/></label>}
 {!o.hasProof&&draft&&<div className="ad-actions"><img src={draft} alt="Proof preview" style={{maxWidth:"100%",maxHeight:180,objectFit:"contain",width:"100%"}}/><Btn disabled={busy} onClick={()=>selectProof("")}>Remove</Btn><Btn className="aa-btn aa-btn--primary" disabled={busy} onClick={()=>{if(confirm("Share this test receipt with the other party and reviewers? It cannot be replaced."))send("proof",{image:draft.split(",")[1]})}}>{busy?"Uploading…":"Upload proof"}</Btn></div>}
 {image&&<img style={{width:"100%",maxWidth:540,display:"block"}} src={"data:image/jpeg;base64,"+image} alt="Order payment proof"/>}
 {error&&<p role="alert">{error}</p>}</div>
}

function RatingStar({lit}){
 return <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" fill={lit?"currentColor":"none"} stroke="currentColor" strokeWidth="1.8" strokeLinejoin="round"><path d="m12 2 3.1 6.4 7 1-5.1 5 1.2 7-6.2-3.3-6.2 3.3 1.2-7-5.1-5 7-1Z"/></svg>
}
function RatingMarks({score}){
 return <span className="review-marks" role="img" aria-label={score+"/5"}>{[1,2,3,4,5].map(n=><RatingStar key={n} lit={n<=score}/>)}</span>
}
function ReviewForm({busy,send,bn}){
 const [score,rate]=R.useState(0),[comment,write]=R.useState("")
 const tr=(en,bd)=>bn?bd:en
 const labels=bn?["তারকা বাছুন","খুব খারাপ","খারাপ","মোটামুটি","ভালো","চমৎকার"]:["Choose a rating","Very poor","Poor","Fair","Good","Excellent"]
 return <form className="trade-review" onSubmit={e=>{
  e.preventDefault()
  if(score&&!busy)send("rate",{rating:score,review_text:comment.trim()})
 }}>
 <fieldset disabled={busy}><legend>{tr("Rate this order","অর্ডারের রেটিং দিন")}</legend>
 <div className="trade-stars">{[1,2,3,4,5].map(n=><label key={n}>
 <input type="radio" name="rating" value={n} required checked={score===n} onChange={()=>rate(n)} aria-label={n+"/5 · "+labels[n]}/>
 <span aria-hidden="true" data-lit={n<=score}><RatingStar lit={n<=score}/></span></label>)}</div>
 <small role="status">{score?score+"/5 · ":""}{labels[score]}</small></fieldset>
 <label><span className="review-caption">{tr("Review (optional)","মন্তব্য (ঐচ্ছিক)")}<small>{comment.length}/300</small></span>
 <textarea className="aa-input" rows={3} value={comment} disabled={busy} onChange={e=>write(e.target.value)} maxLength={300} placeholder={tr("How was your experience?","আপনার অভিজ্ঞতা কেমন ছিল?")}/></label>
 <small>{tr("Reviews may be public. Omit contact and payment details.","মন্তব্য প্রকাশ হতে পারে। যোগাযোগ বা পেমেন্টের তথ্য দেবেন না।")}</small>
 <Btn className="aa-btn aa-btn--primary" type="submit" disabled={!score||busy}>{tr("Submit rating","রেটিং দিন")}</Btn>
 <small>{tr("You can rate this order only once.","একটি অর্ডারে একবারই রেটিং দিতে পারবেন।")}</small></form>
}
function AgentFeedback({o,role,send,busy,bn=false}){
 if(o.status!=="completed")return null
 if(!+o.rating)return role==="customer"?<ReviewForm key={o.id} busy={busy} send={send} bn={bn}/>:null
 return <div className="rep-box trade-reviews"><div className="review-caption"><RatingMarks score={o.rating}/><strong>{bn?"যাচাইকৃত অর্ডার":"Verified order"}</strong></div>
 {(o.review_text||o.agent_reply)&&<><small>{+o.text_public?bn?"প্রকাশিত":"Published":bn?"প্রকাশিত হয়নি":"Not public"}</small><p dir="auto">{o.review_text}</p>
 {o.agent_reply&&<blockquote><b>{bn?"এজেন্ট":"Agent"}</b><p dir="auto">{o.agent_reply}</p></blockquote>}
 {role==="admin"&&<Btn disabled={busy} onClick={()=>send("publishReview",{text_public:!+o.text_public})}>{+o.text_public?"Hide text":"Publish text"}</Btn>}</>}
 {role==="agent"&&!o.agent_reply&&<form onSubmit={e=>{e.preventDefault();send("replyReview",fields(e.currentTarget))}}>
 <label>Public reply · subject to review<textarea className="aa-input" name="agent_reply" required maxLength={300}/></label><Btn type="submit" disabled={busy}>Reply</Btn></form>}</div>
}
function AgentStars({x,inline=false,bn=false}){
 if(!+x.review_count)return <small>{bn?"এখনও যাচাইকৃত রেটিং নেই":"No verified ratings yet"}</small>
 const list=<div className="trade-reviews">{x.reviews.map((r,i)=><article key={i}>
 <div className="review-caption"><RatingMarks score={r.rating}/><small>{r.updated_at.slice(0,10)}</small></div>
 {r.review_text&&<p dir="auto">{r.review_text}</p>}{r.agent_reply&&<blockquote><b>{bn?"এজেন্ট":"Agent"}</b><p dir="auto">{r.agent_reply}</p></blockquote>}
 </article>)}</div>
 return inline?list:<details className="rep-box"><summary>★ {Number(x.rating).toFixed(2)} · {x.review_count} verified ratings</summary>{list}</details>
}
function AgentRanks({cards,prefs}){
 const leaders=cards.filter(x=>x.review_count&&!+prefs[x.id]?.blocked).sort((a,b)=>b.rating-a.rating||b.review_count-a.review_count||b.trades-a.trades||a.id-b.id).slice(0,5)
 return <details className="rep-box"><summary>Top agents · Matching offers</summary>
 <small>Ranked by average stars, then review count and completed orders. Only verified orders count.</small>
 {!leaders.length&&<p>No verified ratings for these offers yet.</p>}
 {leaders.map((x,i)=><div key={x.id} className="agent-line"><strong>#{i+1} · {x.business}</strong><span>★ {x.rating} · {x.trades} trades</span></div>)}</details>
}
function OrderChanges({rows}){
 const prev=R.useRef(new Map()),[notice,set]=R.useState("")
 R.useEffect(()=>{
  const changes=[]
  for(const o of rows){
   const old=prev.current.get(o.id)
   const state=[o.status,o.unread,o.rating,o.agent_reply,o.text_public,o.settled_at].join("|")
   if((old&&old!==state)||(!old&&+o.unread))changes.push("#"+o.id+" · "+o.status+(+o.unread?" · "+o.unread+" unread":""))
   prev.current.set(o.id,state)
  }
  if(changes.length)set(changes.join(" / "))
 },[rows])
 return notice?<div role="status" className="agent-line rep-box">Order update · {notice}<Btn onClick={()=>set("")}>Dismiss</Btn></div>:null
}
function ManualExport({orders}){
 function download(){
  const lines=orders.map(o=>[o.id,o.side,o.status,o.amount,o.price,o.currency,o.commission??"",o.settled_at?"yes":"no"].join(","))
  const url=URL.createObjectURL(new Blob([["Order,Customer side,Status,BAC,Price,Currency,Commission BAC,Settled",...lines].join("\r\n")],{type:"text/csv"}))
  const a=document.createElement("a");a.href=url;a.download="bac-orders.csv";a.click();setTimeout(()=>URL.revokeObjectURL(url),1000)
 }
 return <Btn onClick={download}>CSV · Current page</Btn>
}
