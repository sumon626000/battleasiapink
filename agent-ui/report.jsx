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
 const max=Math.max(.0001,...days.map(x=>x[1]))
 const totals=Object.entries(data.periods)
 return <div className="ad-stack">
 <div className="agent-line"><strong>Commission · BAC</strong><Btn onClick={()=>printReport("Commission report · "+data.today,[...totals.map(([k,v])=>k+" · "+v/10000+" BAC"),...days.map(([day,v])=>day+" · "+v+" BAC")])}>Print / PDF</Btn></div>
 <div className="agent-metrics">{totals.map(([k,v])=><div key={k}>{k}<strong>{v/10000}</strong></div>)}</div>
 {days.some(([,v])=>v>0)?<div style={{display:"grid",gridTemplateColumns:"repeat(7,minmax(0,1fr))",gap:6,alignItems:"end",textAlign:"center",fontSize:12}}>
 {days.map(([day,v])=><div key={day} title={day+" · "+v+" BAC"}>{v}<div style={{height:3+70*v/max,background:"var(--accent)",borderRadius:6,opacity:v?1:.18}}/>{day.slice(5)}</div>)}</div>:<div className="ad-notice">{bn?"গত ৭ দিনে কোনো কমিশন নেই।":"No commission earned in the last 7 days."}</div>}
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
