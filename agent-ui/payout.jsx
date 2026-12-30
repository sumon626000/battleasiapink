export function PayoutAccounts({bn=document.documentElement.lang.startsWith("bn")}) {
 const tr=(en,bd)=>bn?bd:en
 const [data,set]=R.useState(null),[busy,lock]=R.useState(false),[error,fail]=R.useState(""),[edit,select]=R.useState(null)
 async function load(body){
  if(busy)return
  lock(true);fail("")
  try{
   const res=await request("/api/v2/wallet/payout-accounts",body?{method:"POST",body:JSON.stringify(body)}:{})
   set(res.data??res);select(null);if(body)window.dispatchEvent(new Event("payout-change"))
  }catch(e){fail(e.message||tr("Please try again","আবার চেষ্টা করুন"))}
  finally{lock(false)}
 }
 return <details className="pay-book" onToggle={e=>{if(e.currentTarget.open)load();else select(null)}}>
 <summary>{tr("P2P payment accounts","P2P পেমেন্ট অ্যাকাউন্ট")}</summary>
 <div className="pay-content" aria-busy={busy}>
 {busy&&<span role="status">{tr("Loading…","লোড হচ্ছে…")}</span>}
 {error&&<div role="alert">{error} {!data&&<button onClick={()=>load()}>{tr("Retry","আবার চেষ্টা করুন")}</button>}</div>}
 {data&&<>
 <div className="pay-row"><strong>{data.country||tr("Set your profile country","প্রোফাইলে দেশ দিন")} · {data.rows.length}/10</strong>
 {!!data.methods.length&&!edit&&data.rows.length<10&&<button className="aa-btn aa-btn--primary" disabled={busy} onClick={()=>select({})}>+ {tr("Add account","অ্যাকাউন্ট যোগ করুন")}</button>}</div>
 {!data.methods.length&&<small>{tr("No payout methods enabled for this market.","এই দেশে পেমেন্ট মাধ্যম চালু নেই।")}</small>}
 {edit&&<form key={edit.id||0} onSubmit={e=>{e.preventDefault();load({...Object.fromEntries(new FormData(e.currentTarget)),action:edit.id?"edit":"add",...(edit.id?{id:edit.id}:{})})}}>
 <label>{tr("Method","মাধ্যম")}<select className="aa-input" name="method" required defaultValue={edit.method||""}><option value="" disabled>{tr("Choose method","মাধ্যম বাছুন")}</option>{data.methods.map(m=><option key={m}>{m}</option>)}</select></label>
 <label>{tr("Account holder","অ্যাকাউন্টের নাম")}<input name="holder" className="aa-input" required maxLength={100} defaultValue={edit.holder}/></label>
 <label>{tr("Account number or ID","অ্যাকাউন্ট নম্বর বা আইডি")}<input name="account" className="aa-input" required autoComplete="off" minLength={5} maxLength={64} placeholder={edit.id?tr("Re-enter account","আবার নম্বর দিন"):""}/></label>
 <small>{tr("Use your own account. Never enter a PIN or OTP.","নিজের অ্যাকাউন্ট দিন। PIN বা OTP দেবেন না।")}</small>
 <div className="pay-row"><button className="aa-btn aa-btn--primary" disabled={busy}>{tr("Save account","সেভ করুন")}</button><button type="button" disabled={busy} onClick={()=>select(null)}>{tr("Cancel","বাতিল")}</button></div>
 </form>}
 {data.rows.map(row=><div className="pay-item" key={row.id}>
 <strong>{row.method} · •••• {row.last} {!row.available?tr("Unavailable","বন্ধ"):row.primary?tr("✓ Default","✓ ডিফল্ট"):""}</strong>
 <span>{row.holder}</span>
 {!edit&&<div className="pay-row">
 {!row.primary&&row.available&&<button disabled={busy} onClick={()=>load({id:row.id,action:"default"})}>{tr("Make default","ডিফল্ট করুন")}</button>}
 {!!data.methods.length&&<button disabled={busy} onClick={()=>select(row)}>{tr("Edit","সম্পাদনা")}</button>}
 <button disabled={busy} onClick={()=>{if(confirm(tr("Delete this account?","অ্যাকাউন্ট মুছবেন?")))load({id:row.id,action:"delete"})}}>{tr("Delete","মুছুন")}</button>
 </div>}</div>)}
 </>}
 </div></details>
}
