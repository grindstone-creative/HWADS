import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const base = 'http://127.0.0.1:9464';
const browser = await chromium.launch({
    executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless:true,
});
try {
    const page = await browser.newPage();
    const devices = base + '/wp-admin/edit.php?post_type=hpads_device';
    await page.goto(devices);
    const fixture = await (await page.request.get(base+'/wp-content/writer-heartbeat-fixture.json')).json();
    const writerRow = page.getByRole('row').filter({has:page.getByRole('link',{name:'Heartbeat fixture writer',exact:true})});
    await writerRow.getByText('No Writer check-in yet').waitFor();
    const endpoint = id => base+'/?rest_route='+encodeURIComponent('/hpads/v1/usb-writers/'+id+'/heartbeat');
    const auth = {Authorization:'Bearer '+'A'.repeat(43),'X-Writer-Fixture-HTTPS':'1'};
    const send = (id,headers=auth,data={version:'0.6.14'}) => page.request.post(endpoint(id),{headers,data});
    assert.equal((await send(fixture.writer,{'X-Writer-Fixture-HTTPS':'1'})).status(),401);
    assert.equal((await send(fixture.writer,{Authorization:auth.Authorization})).status(),403);
    assert.equal((await send(fixture.tv)).status(),403);
    assert.equal((await send(fixture.disabled)).status(),401);
    assert.equal((await send(fixture.writer,auth,{version:['0.6.14']})).status(),400);
    assert.equal((await send(fixture.writer,auth,{version:'A'.repeat(300)})).status(),413);
    assert.deepEqual(await (await send(fixture.writer)).json(),{ok:true});
    assert.deepEqual(await (await send(fixture.writer)).json(),{ok:true});
    await page.reload();
    await writerRow.getByText(/Online · Last check-in/).waitFor();
    const tvRow = page.getByRole('row').filter({has:page.getByRole('link',{name:'Heartbeat fixture TV',exact:true})});
    await tvRow.getByText('Never seen').waitFor();
    await page.goto(base+'/wp-admin/admin.php?page=hpads-updates');
    await writerRow.getByText('0.6.14',{exact:true}).waitFor();
    await writerRow.getByText(/Online · Last check-in/).waitFor();
    assert.equal(await writerRow.getByRole('checkbox').count(),0);
    console.log('PASS Writer heartbeat authentication, validation and Devices/Player Updates status; playback status stays independent');
} finally {
    await browser.close();
}
