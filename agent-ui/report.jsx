function TrialClock({until}){
 const [now,tick]=R.useState(Date.now)
 R.useEffect(()=>{const timer=setInterval(()=>tick(Date.now()),1000);return ()=>clearInterval(timer)},[])
 const left=Math.max(0,Math.ceil((Date.parse(until)-now)/1000))
 return <small role="timer">{left?"Time left · "+Math.floor(left/60)+":"+String(left%60).padStart(2,"0"):"Payment window closed"}</small>
}
function printReport(title,lines){
 const win=window.open("","_blank")
 if(!win)return
 win.document.title=title
 const h=win.document.createElement("h1")
 h.textContent="BattleAsia · "+title
 win.document.body.style.cssText="font:16px/1.6 system-ui;color:#271949;margin:40px"
 h.style.color="#6536b3"
 win.document.body.append(h)
 for(const row of ["Sandbox · No real payment or BAC transfer",...lines]){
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
 const range=days[0][0]+" – "+data.today
 function exportWeek(){
  const csv=["Date,Commission (test BAC)",...days.map(([day,v])=>day+","+v.toFixed(4))].join("\r\n")
  const link=document.createElement("a")
  link.href=URL.createObjectURL(new Blob([csv],{type:"text/csv;charset=utf-8"}))
  link.download="commission-7d-"+data.today+".csv"
  link.click()
  setTimeout(()=>URL.revokeObjectURL(link.href),2000)
 }
 return <div className="ad-stack agent-report">
 <strong>{tr("Commission · BAC","কমিশন · BAC")}</strong>
 <div className="agent-metrics">{totals.map(([k,v])=><div key={k}>{bn?labels[k]||k:k}<strong>{fmt(v/10000)}</strong></div>)}</div>
 <div className="agent-line"><strong>{tr("Last 7 days","গত ৭ দিন")}</strong><b>{fmt(week)} BAC</b></div>
 <small>{range}</small>
 {week>0?<div className="agent-chart" aria-label={range}>
 {days.map(([day,v])=><div key={day} title={day+" · "+fmt(v)+" BAC"}><div style={{height:3+70*v/max,background:"var(--accent)",borderRadius:6,opacity:v?1:.18}}/>{day.slice(8)}</div>)}</div>:<small>{tr("No commission earned in this period.","এই সময়ে কোনো কমিশন নেই।")}</small>}
 <details><summary>{tr("Daily breakdown","দৈনিক হিসাব")}</summary>{days.map(([day,v])=><div className="agent-line" key={day}><time>{day}</time><b>{fmt(v)} BAC</b></div>)}</details>
 <div className="report-actions"><Btn onClick={exportWeek}>{tr("7-day CSV","৭ দিনের CSV")}</Btn><Btn onClick={()=>printReport("Test commission report · "+data.today,[...totals.map(([k,v])=>k+" · "+v/10000+" BAC"),...days.map(([day,v])=>day+" · "+v+" BAC")])}>{tr("Print / PDF","প্রিন্ট / PDF")}</Btn></div>
 </div>
}
function Proof({o,busy,send,view,payer}){
 const [error,fail]=R.useState(""),[image,set]=R.useState("")
 async function preview(){
  try{set((await view()).image)}catch(e){fail(e.message)}
 }
 function upload(e){
  const file=e.target.files[0]
  if(!file)return
  if(file.size>1048576)return fail("Maximum 1 MB.")
  fail("")
  const reader=new FileReader()
  reader.onload=()=>send("proof",{image:reader.result.split(",")[1]})
  reader.onerror=()=>fail("Cannot read image.")
  reader.readAsDataURL(file)
 }
 return <div>{o.hasProof?<Btn onClick={()=>image?set(""):preview()}>{image?"Hide proof":"View proof"}</Btn>:payer&&["reserved","paid","disputed"].includes(o.status)&&<label>Test proof · JPG, PNG, WebP · 80–2048 px · 1 MB max · no personal data
 <input type="file" disabled={busy} accept="image/png,image/webp,image/jpeg" onChange={upload}/></label>}
 {image&&<img style={{width:"100%",maxWidth:540,display:"block"}} src={"data:image/jpeg;base64,"+image} alt="Order payment proof"/>}
 {error&&<p role="alert">{error}</p>}</div>
}
