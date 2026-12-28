import {i as react} from "./react-BXM82Vr3.js"
import {j as request} from "./index-BmIxVlxY.js"
const R=react()
function Sales({bn}){
 const [data,set]=R.useState(null),[error,fail]=R.useState(""),[busy,lock]=R.useState(false)
 const tr=(en,bd)=>bn?bd:en

 const seq=R.useRef(0)
 async function load(page=0){
  const id=++seq.current
  lock(true);fail("")
  try{
   const res=await request("/api/v2/wallet/agent"+(page?"?report=1&page="+page:""))
   if(id===seq.current)set(res.data??res)
  }catch(e){if(id===seq.current){set(old=>old?.agent?{agent:old.agent}:null);fail(tr("Report unavailable","রিপোর্ট পাওয়া যাচ্ছে না"))}}
  finally{if(id===seq.current)lock(false)}
 }
 R.useEffect(()=>{load();return ()=>{seq.current++}},[])
 const a=data?.agent,h=data?.history
 if(!a)return null
 return <details className="agent-box" onToggle={e=>{if(e.currentTarget.open)load(1);else{seq.current++;lock(false);set({agent:a})}}}>
 <summary>{tr("Agent dashboard","এজেন্ট ড্যাশবোর্ড")}<span>{a.business} · {a.country}</span></summary>
 <div className="agent-content" aria-busy={busy}>
 <div className="agent-line"><strong>{tr("Agent code","এজেন্ট কোড")} · {a.code}</strong><button type="button" className="aa-btn aa-btn--outline" disabled={busy} onClick={()=>load(1)}>{tr("Refresh","রিফ্রেশ")}</button></div>
 {error&&<p role="alert">{error}</p>}
 {busy&&<p role="status">{tr("Loading…","লোড হচ্ছে…")}</p>}
 {h&&<>
 <div className="agent-metrics">{[["completed",tr("Completed","সম্পন্ন")],["pending",tr("Pending","অপেক্ষমাণ")],["rejected",tr("Rejected","বাতিল")]].map(([k,label])=><div key={k}>{label}<strong>{data.sales[k]?.orders||0}</strong>{Number(data.sales[k]?.bac||0).toLocaleString()} BAC</div>)}</div>
 <strong>{tr("Pack history","প্যাকের ইতিহাস")} · {h.total}</strong>
 {!h.total&&<p>{tr("Orders using your agent code will appear here.","আপনার কোড দিয়ে করা অর্ডার এখানে দেখা যাবে।")}</p>}
 {h.data.map(o=><div className="agent-line" key={o.id}><span>#{o.id} · {new Date(o.created_at).toLocaleDateString(bn?"bn-BD":"en-GB")}</span><span>{bn?{completed:"সম্পন্ন",pending:"অপেক্ষমাণ",rejected:"বাতিল"}[o.status]:o.status}</span><b>{o.coin_amount} BAC</b></div>)}
 {h.last_page>1&&<div className="agent-line">{[-1,1].map(n=><button type="button" key={n} className="aa-btn aa-btn--outline" disabled={busy||h.current_page+n<1||h.current_page+n>h.last_page} onClick={()=>load(h.current_page+n)}>{n<0?tr("Previous","আগের"):tr("Next","পরের")}</button>)}</div>}
 </>}
 <small>{tr("Pack totals exclude commission. Direct trading is disabled.","প্যাকের মোট পরিমাণে কমিশন অন্তর্ভুক্ত নয়। সরাসরি কেনাবেচা বন্ধ।")}</small>
 </div></details>
}
