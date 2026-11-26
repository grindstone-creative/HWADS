export async function migrationBrowser(page, base, bundlePath) {
  await page.goto(base+'/wp-admin/');
  await page.goto(base+'/wp-admin/admin.php?page=hwads-migration&export_type=playlist');
  await page.locator('input[name="export_ids[]"]').first().check();
  await page.getByRole('button',{name:'Preview selected export',exact:true}).click();
  await page.getByRole('heading',{name:'Export preview',exact:true}).waitFor();
  const downloaded=page.waitForEvent('download');
  await page.getByRole('button',{name:'Download reviewed export',exact:true}).click();
  const download=await downloaded;await download.saveAs(bundlePath);
  console.log('PASS selected playlist export preview and download');
  await page.goto(base+'/wp-admin/admin.php?page=hwads-migration');
  await page.locator('input[name=bundle]').setInputFiles(bundlePath);
  await page.getByRole('button',{name:'Upload bundle for selection',exact:true}).click();
  await page.getByRole('heading',{name:'Choose what to import',exact:true}).waitFor();
  const select=page.locator('select[name^="reuse["]');
  let mapped=0;for(let i=0;i<await select.count();i++){const options=select.nth(i).locator('option');const labels=await options.allTextContents();const location=labels.findIndex(t=>t.includes(' → '));if(location>0){await select.nth(i).selectOption(await options.nth(location).getAttribute('value'));mapped++;}}
  await page.getByRole('button',{name:'Review selected import',exact:true}).click();
  await page.waitForLoadState('load');
  if(!await page.getByRole('heading',{name:'Final import preview',exact:true}).count())throw Error(await page.locator('body').innerText());
  if(!mapped||!(await page.locator('body').innerText()).includes('Use existing:'))throw Error('Destination mapping missing');
  await page.getByRole('button',{name:'Import reviewed selection',exact:true}).click();
  await page.locator('.notice-success').filter({hasText:'Created'}).waitFor();
  if((await page.locator('body').innerText()).includes('Sorry, you are not allowed'))throw Error('Import denied');
  console.log('PASS upload, selection, existing destinations, review and commit');
}
