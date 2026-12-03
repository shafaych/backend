const {chromium}=require('playwright');const fs=require('fs');
(async()=>{const b=await chromium.launch();const p=await b.newPage({viewport:{width:720,height:1280}});
await p.goto('file://'+process.cwd()+'/'+(process.env.PAGE||'index.html'));fs.mkdirSync('frames',{recursive:true});
const FPS=30,N=(+process.env.DUR||42)*FPS;const only=process.argv[2];
if(only){for(const t of only.split(',')){await p.evaluate(t=>setT(t),+t);await p.screenshot({path:`frames/${process.env.PAGE||'x'}_${t}.png`})}}
else for(let i=0;i<N;i++){await p.evaluate(t=>setT(t),i/FPS);await p.screenshot({path:`frames/f_${String(i).padStart(5,'0')}.png`})}
await b.close()})()
