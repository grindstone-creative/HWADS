import assert from 'node:assert/strict';
import { chromium } from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const base = process.env.HIVERTISE_TEST_URL || 'http://127.0.0.1:9517';
const api = base + '/?rest_route=/wc/store/v1';
const fixture = base + '/woo-credits-fixture.php';
const browser = await chromium.launch({ executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless:true });
try {
    const admin = await browser.newPage();
    const localOnly = route => {
        const request = route.request();
        return request.url().startsWith(base + '/') && !['font', 'image'].includes(request.resourceType())
            ? route.continue() : route.abort();
    };
    await admin.route('**/*', localOnly);
    const open = (page, url) => page.goto(url, {waitUntil:'domcontentloaded',timeout:90000});
    await open(admin, base + '/wp-admin/');
    async function state(operation = '', order = 0) {
        const response = await admin.request.post(fixture, { form:{op:operation, order} });
        assert.equal(response.status(), 200, (await response.text()).slice(0,500));
        return response.json();
    }
    let info = await state();
    if (!process.env.HIVERTISE_TEST_REUSE) {
        assert.equal(info.enabled, false, 'An old enabled flag must not start credit sales');
        assert.equal(info.product, null);
        await open(admin, info.billing);
        await admin.getByText('Online credit purchases', {exact:true}).click();
        await admin.getByRole('button', {name:'Create Advertising Credits draft'}).click();
        await admin.waitForURL(/post\.php.*action=edit/, {waitUntil:'domcontentloaded'});
        info = await state();
        assert.equal(info.product.status, 'draft');
        assert.deepEqual(Object.entries(info.packs).map(([units, row]) => [Number(units), Number(row.price)]), [[95,95],[190,180],[285,255]]);
        await state('publish');
        await open(admin, info.billing);
        await admin.getByText('Online credit purchases', {exact:true}).click();
        await admin.getByRole('button', {name:'Enable online credit purchases'}).click();
        info = await state();
    }
    assert.equal(info.enabled, true);
    assert.equal(info.balance.available, 190);
    assert.equal(info.balance.legacy, 2);
    console.log('PASS draft creation, pack pricing and opt-in checkout');

    async function customer(which) {
        const context = await browser.newContext();
        await context.route('**/*', localOnly);
        await context.addCookies([
            {name:'playground_auto_login_already_happened',value:'1',url:base},
            ...Object.entries(info.cookies[which] || {}).map(([name,value]) => ({name,value,url:base})),
        ]);
        return context;
    }
    async function cartRequest(context, path, data) {
        const cart = await context.request.get(api + '/cart');
        assert.ok(cart.ok(), await cart.text());
        return context.request.post(api + path, {headers:{Nonce:cart.headers().nonce}, data});
    }

    const anon = await customer('none');
    const anonPage = await anon.newPage();
    await open(anonPage, info.product.url);
    assert.ok(await anonPage.getByText('Sign in to buy advertising credits').isVisible(), (await anonPage.locator('body').innerText()).slice(0,700));
    const rejected = await cartRequest(anon, '/cart/add-item', {id:info.packs[95].id, quantity:1});
    assert.ok(!rejected.ok(), 'Guest must not add a credit pack');
    await anon.close();

    const buyer = await customer('single');
    const page = await buyer.newPage();
    await open(page, info.product.url);
    assert.ok(await page.getByText('Pilot advertiser', {exact:true}).isVisible());
    assert.equal(await page.locator('form.variations_form [name=attribute_credit-pack]').count(), 1);
    const bad = await cartRequest(buyer, '/cart/add-item', {
        id:info.packs[95].id, quantity:1, extensions:{hivertise:{advertiser:info.other}},
    });
    assert.ok(!bad.ok(), 'Buyer must not credit an unrelated advertiser');
    await page.locator('[name=attribute_credit-pack]').selectOption({label:'190 credits'});
    const submit = page.getByRole('button', {name:'Add to cart',exact:true});
    await submit.click();
    await open(page, info.checkout);
    await page.locator('#billing_first_name').fill('Test');
    const address = {first_name:'Test',last_name:'Advertiser',company:'',address_1:'1 Test Street',
        address_2:'',city:'Memphis',state:'TN',postcode:'38103',country:'US',
        email:'buyer@example.test',phone:'9015550101'};
    const checkoutNonce = await page.locator('#woocommerce-process-checkout-nonce').inputValue();
    const classicFields = Object.fromEntries(Object.entries(address).map(([key,value]) => ['billing_'+key,value]));
    const classic = await page.request.post(base+'/?wc-ajax=checkout', {form:{
        ...classicFields, 'woocommerce-process-checkout-nonce':checkoutNonce, payment_method:'bacs',
    }});
    const payment = await classic.json();
    assert.equal(payment.result, 'success', JSON.stringify(payment));
    const classicId = Number(payment.redirect.match(/order-received\/(\d+)/)?.[1]);
    assert.ok(classicId, JSON.stringify(payment));
    let snapshot = await state('', classicId);
    assert.equal(snapshot.order.status, 'on-hold');
    assert.equal(snapshot.order.lines[0].advertiser, info.advertiser);
    assert.equal(snapshot.order.lines[0].units, 190);
    assert.equal(snapshot.balance.available, 190);
    snapshot = await state('paid', classicId);
    assert.equal(snapshot.balance.available, 380);
    assert.equal(snapshot.balance.legacy, 2);
    assert.equal(snapshot.other_balance.available, 0);
    const purchase = snapshot.entries.filter(row => Number(row.order_id) === classicId);
    assert.equal(purchase.length, 1, 'One paid line, one grant after repeated payment notifications');
    assert.equal(JSON.parse(purchase[0].details).paid_cents, 18000);
    snapshot = await state('refund', classicId);
    assert.match(snapshot.order.review, /refund/i);
    assert.equal(snapshot.balance.available, 380, 'Refunds are flagged for review');
    await buyer.close();
    console.log('PASS classic storefront, authorized credit grant and review');

    async function blockOrder(units, account = info.advertiser, which = 'single') {
        const context = await customer(which);
        const added = await cartRequest(context, '/cart/add-item', {
            id:info.packs[units].id, quantity:1, extensions:{hivertise:{advertiser:account}},
        });
        assert.ok(added.ok(), await added.text());
        const cart = await added.json();
        assert.ok(cart.items[0].item_data.some(item => item.key === 'Advertiser account'));
        const checkout = await cartRequest(context, '/checkout', {
            billing_address:address, shipping_address:address, payment_method:'bacs', payment_data:[],
        });
        assert.ok(checkout.ok(), await checkout.text());
        const order = await checkout.json();
        assert.ok(Number(order.order_id), JSON.stringify(order));
        await context.close();
        return Number(order.order_id);
    }

    const failedId = await blockOrder(95);
    snapshot = await state('fail', failedId);
    assert.equal(snapshot.balance.available, 380);
    const statusOnlyId = await blockOrder(95);
    snapshot = await state('processing', statusOnlyId);
    assert.equal(snapshot.balance.available, 380);
    const retryId = await blockOrder(285, info.other, 'multi');
    snapshot = await state('retry', retryId);
    assert.equal(snapshot.other_balance.available, 0);
    assert.equal(snapshot.order.scheduled, true);
    snapshot = await state('retry_worker', retryId);
    assert.equal(snapshot.other_balance.available, 285);
    assert.equal(snapshot.balance.available, 380);
    assert.equal(snapshot.order.review, '');
    console.log('PASS WooCommerce storefront, variable credit packs, guest and account restrictions, Classic and Store API checkout, automatic fulfillment, retry, duplicate, failed payment, and refund review');
} finally {
    await browser.close();
}
