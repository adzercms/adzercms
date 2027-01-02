// ACMS-UI-0313
const ENTERED = '.account.entered';

const left = async (page) => {
    await page.locator(ENTERED).click();
    await page.locator('#account-menu a[href*="_switch_user=_exit"]').click();
};

module.exports = { ENTERED, left };
