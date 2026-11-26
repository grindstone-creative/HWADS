export async function checkRoleDashboards(browser,base,fixtures,outputDir) {
  for(const [role,fixture] of Object.entries(fixtures)) {
    const context=await browser.newContext({viewport:{width:1440,height:1000}});
    await context.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:base},...Object.entries(fixture.cookies).map(([name,value])=>({name,value,url:base}))]);
    const page=await context.newPage();await page.goto(base+'/wp-admin/admin.php?page=hpads-dashboard');
    const dashboard=page.locator('.hwads-role-dashboard');await dashboard.waitFor();
    if(await dashboard.getAttribute('data-dashboard-role')!==fixture.profile)throw Error('Wrong profile for '+role);
    if(await dashboard.locator('table').count())throw Error('Record list on dashboard');
    if(role==='hpads_owner' && await dashboard.getAttribute('data-dashboard-layout')!=='approvals-first')throw Error('SuperAdmin design mismatch');
    if(role==='hpads_venue_admin' && await dashboard.getAttribute('data-dashboard-layout')!=='action-focused')throw Error('Venue Admin design mismatch');
    if(['hpads_owner','hpads_venue_admin','hpads_designer'].includes(role))await page.screenshot({path:outputDir+'/'+role+'.png',fullPage:true});
    const first=dashboard.locator('a.button').first();if(await first.count()){const response=await page.request.get(await first.getAttribute('href'));if(response.status()!==200)throw Error('Dashboard action denied for '+role+': '+response.status());}
    const work=dashboard.locator('a[href*="work_status="]').first();
    if(await work.count()){const target=await work.getAttribute('href');await page.goto(target);await page.locator('.wp-list-table').waitFor();if(!await page.locator('select[name=work_status]').inputValue())throw Error('Work filter lost');}
    await page.goto(base+'/wp-admin/admin.php?page=hpads-dashboard');await page.setViewportSize({width:390,height:844});
    if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+2))throw Error('Mobile overflow '+role);
    console.log('PASS role dashboard and mobile layout '+role);await context.close();
  }
}
