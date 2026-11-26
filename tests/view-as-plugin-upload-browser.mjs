// Run against an isolated WordPress fixture logged in as SuperAdmin.
export async function viewAsPluginUpload(page, base, initialZip, replacementZip) {
  await page.goto(base+'/wp-admin/admin.php?page=hpads-dashboard');
  await page.goto(await page.locator('#wp-admin-bar-hwads-view-hpads_team_admin a').getAttribute('href'));
  await page.getByRole('link',{name:'Add New Plugin',exact:true}).click();
  await page.locator('#pluginzip').setInputFiles(initialZip);
  await page.locator('#install-plugin-submit').click();
  await page.getByRole('link',{name:'Activate Plugin',exact:true}).click();
  await page.waitForURL('**/admin.php?page=hpads-dashboard');
  await page.getByRole('link',{name:'Add New Plugin',exact:true}).click();
  await page.locator('#pluginzip').setInputFiles(replacementZip);
  await page.locator('#install-plugin-submit').click();
  await page.getByRole('link',{name:'Replace current with uploaded',exact:true}).click();
  await page.waitForLoadState();
  const text=await page.locator('body').innerText();
  if(!/updated successfully|installed successfully/i.test(text))throw Error(text);
  const bad=await page.request.post(base+'/wp-admin/update.php?action=upload-plugin',{form:{_wpnonce:'invalid'}});
  if(bad.status()!==403)throw Error('Missing upload nonce accepted');
}
