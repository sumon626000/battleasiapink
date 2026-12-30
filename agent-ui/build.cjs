const fs=require('fs'),path=require('path')
const source=name=>fs.readFileSync(path.join(__dirname,name+'.jsx'),'utf8')
for(const folder of ['admin','shop']){
 const src=source(folder)+'\n'+source('desk')+'\n'+source('report')+'\n'+source('portal')+'\n'+source('manual')+(folder==='shop'?'\n'+source('apply')+'\n'+source('payout'):'')
 const out=require('esbuild').transformSync(src,{loader:'jsx',jsxFactory:'R.createElement',jsxFragment:'R.Fragment',format:'esm'}).code
 fs.writeFileSync(path.join(process.argv[2]||path.join(__dirname,'../public_html'),folder,'assets/agents.js'),out)
}
