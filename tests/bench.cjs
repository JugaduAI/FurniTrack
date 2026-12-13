const {chromium} = require('playwright-core');
const {performance} = require('node:perf_hooks');
(async () => {
  const browser = await chromium.launch({executablePath:'/usr/bin/google-chrome',args:['--no-sandbox','--disable-background-networking','--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE localhost, EXCLUDE 127.0.0.1']});
  const samples={before:{},after:{}};
  async function timing(label, metric, fn) {
    const start=performance.now();
    await fn();
    (samples[label][metric]??=[]).push(Math.round(performance.now()-start));
  }
  async function trial(label) {
    const origin='http://127.0.0.1:'+(label==='before'?'8081':'8080');
    const ctx=await browser.newContext();
    try {
      const page=await ctx.newPage();
      const view=label==='before'?page:page.frameLocator('#workspace');
      await timing(label,'sign-in form', async()=>{
        await page.goto(origin+'/',{waitUntil:'commit'});
        await view.locator('[name=username]').waitFor();
      });
      await view.locator('[name=username]').fill('owner');
      await view.locator('[name=password]').fill(process.env.FT_OWNER_PASSWORD);
      async function visit(metric, trigger, suffix) {
        const loaded=page.waitForEvent('framenavigated',{predicate:f=>f.url().endsWith(suffix)});
        await timing(label,metric,async()=>{
          await trigger();
          const frame=await loaded;
          await frame.waitForLoadState('domcontentloaded');
          await frame.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
        });
      }
      await visit('owner sign-in to dashboard',()=>view.locator('button[type=submit]').click(),'/owner/dashboard.php');
      for(const [link,file] of [['Products','products'],['Create Bill','billing'],['Business Reports','reports']]) {
        await visit(link,()=>view.getByRole('navigation').getByRole('link',{name:link,exact:true}).click(),'/owner/'+file+'.php');
      }
    } finally {await ctx.close();}
  }
  try {
    for(let i=0;i<5;i++) for(const label of i%2?['after','before']:['before','after']) await trial(label);
    for(const label of ['before','after']) for(const [name,values] of Object.entries(samples[label])) {
      console.log('BENCH',label,name,'median_ms',values.slice().sort((a,b)=>a-b)[2],'samples',values.join(','));
    }
  } finally {await browser.close();}
})().catch(e=>{console.error(e.message);process.exitCode=1;});
