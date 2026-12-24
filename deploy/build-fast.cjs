const fs=require("node:fs"),path=require("node:path");
const build=require('esbuild')
const root=path.resolve(__dirname,'../public_html')
async function main(){
const assets=path.join(root,'assets')
const landing='LandingArena-premium-v14.js'
const entry='index-TJeaGhiq.js'
const src=fs.readFileSync(path.join(assets,entry),'utf8')
const deps=JSON.parse(src.match(/m\.f=(\[.*?\])/)[1])
// Inline pure icon modules only. Keep shared React, state, router and API singletons external.
const icons=new Set(fs.readdirSync(assets).filter(f=>f.endsWith('.js')&&fs.statSync(path.join(assets,f)).size<3000&&fs.readFileSync(path.join(assets,f),'utf8').includes('from"./createLucideIcon-')))
const result=await build.build({absWorkingDir:assets,entryPoints:[landing],bundle:true,minify:true,format:'esm',charset:'utf8',target:'es2020',outfile:'landing-fast-1.js',metafile:true,plugins:[{name:'icons',setup(b){
 b.onResolve({filter:/^\.\//},args=>args.kind==='entry-point'||icons.has(args.path.slice(2))?undefined:{path:args.path,external:true})
}}]})
const packed=new Set(Object.keys(result.metafile.inputs))
const match=/default:e\.LandingArena\}\)\),__vite__mapDeps\((\[[\d,]+\])\)/
const original=src.match(match)[1]
const list=JSON.parse(original).filter(i=>!packed.has(path.basename(deps[i]))&&i!==31)
fs.writeFileSync(path.join(assets,'player-fast-1.js'),src.replace(match,x=>x.replace(original,JSON.stringify(list))))
console.log('Bundled',packed.size-1,'icons')
// Run with esbuild 0.28.2. Each CSS bundle lists its inputs in cascade order.
for (const site of ['','shop/']) {
  const dir=path.join(root,site,'assets')
  const file=path.join(dir,'ui-fast-1.css')
  const header=fs.readFileSync(file,'utf8').split('*/')[0].trimStart().slice(2)
  const css=JSON.parse(header).map(name=>fs.readFileSync(path.join(dir,name),'utf8').replace(/^\uFEFF/,'')).join('\n')
  fs.writeFileSync(file,'/*'+header+'*/\n'+css)
}
}
main().catch(err=>{console.error(err);process.exitCode=1})
