const { test, expect } = require('@playwright/test');

const PAGE = '/admin/references';

const FORM = `<form id="presets">
    <select name="provider">
        <option value="">-</option>
        <option value="1" data-sets="type=pppoe">One</option>
        <option value="2" data-sets="type=dhcp">Two</option>
        <option value="other">Other</option>
    </select>
    <label><input type="radio" name="type" value="pppoe">pppoe</label>
    <label><input type="radio" name="type" value="dhcp">dhcp</label>
    <div data-when="type=pppoe"><input name="login" required></div>
    <div data-when="type=pppoe&provider=1"><input name="vlan"></div>
    <div data-when="type=dhcp;provider=1"><input name="either"></div>
    <div data-when="type=pppoe"><label><input type="radio" name="ready" value="yes" required>yes</label></div>
    <p data-when="ready=">guide</p>
    <input name="provider_name">
    <a data-from="provider_name" data-url="https://search.test/?text={} support" href="https://search.test/?text= support">search</a>
    <input name="port">
    <div data-when="port~^[0-9]*$"><input name="target"></div>
    <div data-places>
        <input type="text" name="title" value="Crane ">
        <textarea name="text">Lifts  and more</textarea>
        <select data-inserts><option value="">-</option><option value="{Load}">Load</option></select>
    </div>
</form>`;

const field = (page, selector) => page.locator(`#presets ${selector}`);

test.beforeEach(async ({ page }) => {
    await page.goto(PAGE);
    await page.locator('.panel-content').evaluate((content, html) => content.insertAdjacentHTML('afterbegin', html), FORM);
});

test('[ACMS-UI-0110] a choice option sets the field it names and the field stays editable', async ({ page }) => {
    await field(page, 'select[name="provider"]').selectOption('1');
    await expect(field(page, 'input[value="pppoe"]'), 'the option sets its field').toBeChecked();
    await expect(field(page, 'input[name="login"]'), 'the set value opens the fields of its condition').toBeVisible();

    await field(page, 'input[value="dhcp"]').check();
    await field(page, 'select[name="provider"]').selectOption('other');
    await expect(field(page, 'input[value="dhcp"]'), 'the set field stays editable, an option without a preset keeps it').toBeChecked();
    await expect(field(page, 'input[name="login"]')).toBeHidden();
});

test('[ACMS-UI-0027] a field shows while a value of the list or a pattern holds, on several conditions — all of them, on several sets — any set', async ({ page }) => {
    await field(page, 'input[name="port"]').fill('5020');
    await expect(field(page, 'input[name="target"]'), 'a value matching the pattern holds').toBeVisible();
    await field(page, 'input[name="port"]').fill('5020-5030');
    await expect(field(page, 'input[name="target"]'), 'the pattern is checked as the person types').toBeHidden();

    await field(page, 'select[name="provider"]').selectOption('other');
    await expect(field(page, 'input[name="either"]'), 'no set holds').toBeHidden();
    await field(page, 'select[name="provider"]').selectOption('1');
    await expect(field(page, 'input[name="vlan"]'), 'all conditions hold').toBeVisible();
    await expect(field(page, 'input[name="either"]'), 'one set holds').toBeVisible();

    await field(page, 'input[name="ready"]').check();
    await expect(field(page, 'p'), 'a shown choice drives its dependants').toBeHidden();

    await field(page, 'input[value="dhcp"]').check();
    await expect(field(page, 'input[name="vlan"]'), 'one condition fails').toBeHidden();
    await expect(field(page, 'input[name="either"]'), 'the other set holds').toBeVisible();
    await expect(field(page, 'p'), 'a hidden choice counts as empty for its dependants').toBeVisible();
    expect(await page.locator('#presets').evaluate((form) => form.checkValidity()), 'a hidden required field does not hold the form').toBe(true);
    expect(await page.locator('#presets').evaluate((form) => [...new FormData(form).keys()]), 'a hidden field is not sent')
        .toEqual(['provider', 'type', 'either', 'provider_name', 'port', 'title', 'text']);
});

test('[ACMS-UI-0237] a choice inserts a place of a template where the cursor was', async ({ page }) => {
    await field(page, 'textarea[name="text"]').evaluate((area) => { area.focus(); area.setSelectionRange(6, 6); });
    await field(page, 'select[data-inserts]').selectOption('{Load}');
    await expect(field(page, 'textarea[name="text"]')).toHaveValue('Lifts {Load} and more');
    await expect(field(page, 'textarea[name="text"]'), 'typing goes on after the place').toBeFocused();
    await expect(field(page, 'select[data-inserts]'), 'the next choice of the same place is a change again').toHaveValue('');

    await field(page, 'input[name="title"]').press('End');
    await field(page, 'select[data-inserts]').selectOption('{Load}');
    await expect(field(page, 'input[name="title"]')).toHaveValue('Crane {Load}');
});

test('[ACMS-UI-0111] a link carries the value of the field it names', async ({ page }) => {
    await page.evaluate(() => document.addEventListener('click', (event) => event.preventDefault()));
    await field(page, 'input[name="provider_name"]').evaluate((input) => input.value = 'Local ISP');
    await field(page, 'a[data-from]').click();
    await expect(field(page, 'a[data-from]'), 'a value set without typing goes into the address too').toHaveAttribute('href', 'https://search.test/?text=Local%20ISP support');
});
