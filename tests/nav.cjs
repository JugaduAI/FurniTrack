const { chromium } = require('playwright-core');
(async () => {
  const browser = await chromium.launch({executablePath:'/usr/bin/google-chrome',args:['--no-sandbox']});
  try {
    const page = await browser.newPage();
    const origin = 'http://127.0.0.1:8080';
    await page.route('**/*', route => route.request().url().startsWith(origin) ? route.continue() : route.abort());
    await page.goto(origin+'/');
    const view = page.frameLocator('#workspace');
    await view.locator('[name=username]').fill('owner');
    await view.locator('[name=password]').fill(process.env.FT_OWNER_PASSWORD);
    await view.locator('button[type=submit]').click();
    await view.getByRole('navigation').getByRole('link',{name:'Business Reports'}).click();
    await view.locator('h1').filter({hasText:'Business Reports'}).waitFor();
    const root = () => {if(page.url() !== origin+'/') throw Error('Unexpected outer address '+page.url());};
    root();
    await view.locator('[name=from]').fill('2020-03-15');
    await view.getByRole('button',{name:'Apply dates'}).click();
    await page.waitForFunction(()=>history.state?.view?.includes('from=2020-03-15'));
    await page.reload();
    await view.locator('[name=from]').waitFor();
    if (await view.locator('[name=from]').inputValue() !== '2020-03-15') throw Error('Filter lost after refresh');
    await view.getByRole('navigation').getByRole('link',{name:'Products',exact:true}).click();
    await page.waitForFunction(()=>history.state?.view?.includes('/owner/products.php'));
    await page.goBack({waitUntil:'commit'});
    await view.getByRole('button',{name:'Apply dates'}).waitFor();
    root();
    await page.goForward({waitUntil:'commit'});
    await view.getByRole('navigation').getByRole('link',{name:'Products',exact:true}).waitFor();
    await page.waitForFunction(()=>document.querySelector('iframe').contentWindow.location.pathname.endsWith('products.php'));
    root();
    await page.goto(origin+'/owner/reports.php');
    await view.getByRole('button',{name:'Apply dates'}).waitFor();
    root();
    console.log('Chromium passed sign-in, navigation, report filters, refresh, back, forward, and a direct link at the main URL.');
  } finally {await browser.close();}
})().catch(e=>{console.error(e.message);process.exitCode=1});
