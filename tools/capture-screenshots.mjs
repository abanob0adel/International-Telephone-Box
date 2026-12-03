#!/usr/bin/env node
/**
 * Capture the WordPress.org listing screenshots (screenshot-1 … screenshot-7)
 * into `.wordpress-org/`, in the order of `== Screenshots ==` in readme.txt.
 *
 * Tools in `tools/` are not shipped with the plugin (.distignore).
 *
 * 1. Boot the two demo sites from the repository root, each in its own
 *    terminal (the blueprints install WooCommerce and Contact Form 7, create
 *    the example product, /contact/, /classic-checkout/, /checkout/ and the
 *    demo mu-plugin):
 *
 *      npx @wp-playground/cli@latest server --port=9410 --wp=7.1 --php=8.3 --login \
 *        --mount=.:/wordpress/wp-content/plugins/international-telephone-box \
 *        --blueprint=tools/screenshots/blueprint.json
 *
 *      npx @wp-playground/cli@latest server --port=9411 --wp=7.1 --php=8.3 --login \
 *        --mount=.:/wordpress/wp-content/plugins/international-telephone-box \
 *        --blueprint=tools/screenshots/blueprint-ar.json
 *
 *    For the phone verification shots (8-11), also boot
 *    tools/screenshots/blueprint-otp.json (e.g. on port 9412) and set
 *    INTELEBOX_SITE_OTP=http://127.0.0.1:9412. INTELEBOX_ONLY_OTP=1 skips 1-7.
 *
 * 2. Install Playwright (Chromium) once, outside the plugin:
 *
 *      npm install --prefix /tmp/intelebox-playwright playwright
 *      PLAYWRIGHT_PATH=/tmp/intelebox-playwright/node_modules \
 *        node tools/capture-screenshots.mjs
 *
 *    (Chromium is downloaded by `npm exec -- playwright install chromium`. If
 *    Playwright is resolvable from the current directory, PLAYWRIGHT_PATH can
 *    be omitted.)
 *
 * Each shot is cropped to the part that matters. Playwright's device scale
 * factor is 2, so the files are 2x sharp. Anything above 1 MB is downscaled
 * with `sips` (macOS) at the end, because WordPress.org rejects large files.
 */

import { createRequire } from "node:module";
import { execFileSync } from "node:child_process";
import { mkdir, readdir, stat } from "node:fs/promises";
import path from "node:path";

const require = createRequire(import.meta.url);

const SITE = process.env.INTELEBOX_SITE || "http://127.0.0.1:9410";
const SITE_AR = process.env.INTELEBOX_SITE_AR || "http://127.0.0.1:9411";
// Phone verification shots (8-11), from tools/screenshots/blueprint-otp.json:
// OTP on, with a fake provider that sends nothing and accepts 123456.
const SITE_OTP = process.env.INTELEBOX_SITE_OTP || "";
const OUT = path.resolve(process.cwd(), ".wordpress-org");
const MAX_BYTES = 1024 * 1024;

function loadPlaywright() {
  const candidates = [process.env.PLAYWRIGHT_PATH, "playwright"].filter(Boolean);
  for (const candidate of candidates) {
    // PLAYWRIGHT_PATH points at a node_modules directory; a bare name is
    // resolved from this file's own node_modules.
    const target = candidate.endsWith("node_modules")
      ? path.join(candidate, "playwright")
      : candidate;
    try {
      return require(target);
    } catch (error) {
      // Try the next location.
    }
  }
  throw new Error(
    "Playwright is not installed. Run: npm install --prefix /tmp/intelebox-playwright playwright\n" +
      "then PLAYWRIGHT_PATH=/tmp/intelebox-playwright/node_modules node tools/capture-screenshots.mjs"
  );
}

/** Open a site in a fresh browser context, logged in (Playground auto-login). */
async function openSite(browser, base, viewport = { width: 1280, height: 1200 }) {
  const context = await browser.newContext({
    viewport,
    deviceScaleFactor: 2,
    // Use the site's language for browser-level text, e.g. validation bubbles.
    locale: base === SITE_AR ? "ar" : "en-US",
  });
  const page = await context.newPage();
  // Visiting the front page first sets the auto-login cookie that also opens
  // /wp-admin/ for the Phone Box pages.
  await page.goto(`${base}/`, { waitUntil: "networkidle" });
  return { context, page };
}

/** Wait until intl-tel-input has enhanced the phone field. */
async function waitForPhone(page, selector = 'input[type="tel"]') {
  await page.waitForSelector(`${selector}.iti__tel-input`, { timeout: 30000 });
  await page.evaluate(() => document.fonts.ready);
}

/** Pick a country with the intl-tel-input instance, never the IP lookup. */
async function pickCountry(page, iso, selector = 'input[type="tel"]') {
  await page.evaluate(
    ({ selector, iso }) => {
      const input = document.querySelector(selector);
      const iti = window.intlTelInput.getInstance(input);
      iti.setSelectedCountry(iso);
    },
    { selector, iso }
  );
}

/** Type digits into the already focused phone field, so it formats as typed. */
async function typeNumber(page, digits, selector = 'input[type="tel"]') {
  const input = page.locator(selector).first();
  await input.click();
  await input.fill("");
  await input.pressSequentially(digits, { delay: 50 });
  await page.waitForTimeout(300);
}

/** Union of the document rectangles of every matched element. */
async function unionRect(page, selectors, pad = 24) {
  return page.evaluate(
    ({ selectors, pad }) => {
      const boxes = [];
      for (const selector of selectors) {
        for (const element of document.querySelectorAll(selector)) {
          const rect = element.getBoundingClientRect();
          if (!rect.width || !rect.height) continue;
          boxes.push({
            left: rect.left + window.scrollX,
            top: rect.top + window.scrollY,
            right: rect.right + window.scrollX,
            bottom: rect.bottom + window.scrollY,
          });
        }
      }
      if (!boxes.length) return null;
      const left = Math.max(0, Math.min(...boxes.map((b) => b.left)) - pad);
      const top = Math.max(0, Math.min(...boxes.map((b) => b.top)) - pad);
      const right = Math.max(...boxes.map((b) => b.right)) + pad;
      const bottom = Math.max(...boxes.map((b) => b.bottom)) + pad;
      return {
        x: Math.round(left),
        y: Math.round(top),
        width: Math.round(Math.min(right, document.documentElement.scrollWidth) - left),
        height: Math.round(bottom - top),
      };
    },
    { selectors, pad }
  );
}

/** Screenshot the union of `selectors` into `.wordpress-org/<name>`. */
async function shoot(page, name, selectors, pad = 24) {
  const clip = await unionRect(page, selectors, pad);
  if (!clip) throw new Error(`Nothing to capture for ${name} (${selectors.join(", ")})`);
  await shootClip(page, name, clip);
}

/** Screenshot an explicit document rectangle. */
async function shootClip(page, name, clip) {
  await page.screenshot({
    path: path.join(OUT, name),
    fullPage: true,
    clip,
    type: "png",
  });
  console.log(`  wrote ${name} (${clip.width}x${clip.height} CSS px)`);
}

/** Shot 1: the phone field on a page, flag + dial code + formatted number. */
async function shot1(browser) {
  const { context, page } = await openSite(browser, SITE);
  await page.goto(`${SITE}/contact/`, { waitUntil: "networkidle" });
  await waitForPhone(page);
  await page.fill('input[name="your-name"]', "Omar Hassan");
  await page.fill('input[name="your-email"]', "omar@example.com");
  await pickCountry(page, "eg");
  await typeNumber(page, "1012345678");
  await page.evaluate(() => window.scrollTo(0, 0));
  await shoot(page, "screenshot-1.png", ["main h1", "form.wpcf7-form"], 28);
  await context.close();
}

/** Shot 2: the country list open, with search. */
async function shot2(browser) {
  const { context, page } = await openSite(browser, SITE);
  await page.goto(`${SITE}/contact/`, { waitUntil: "networkidle" });
  await waitForPhone(page);
  await page.fill('input[name="your-name"]', "Omar Hassan");
  await page.fill('input[name="your-email"]', "omar@example.com");
  await page.click(".iti__selected-country");
  await page.waitForSelector(".iti__country-selector:not(.iti__hide)");
  await page.fill(".iti__search-input", "uni");
  await page.waitForTimeout(400);
  await shoot(page, "screenshot-2.png", ["main h1", "form.wpcf7-form", ".iti__country-selector"], 28);
  await context.close();
}

/** Shot 3: classic checkout, an invalid number stopped by the error message. */
async function shot3(browser) {
  const { context, page } = await openSite(browser, SITE);
  await page.goto(`${SITE}/classic-checkout/`, { waitUntil: "networkidle" });
  await waitForPhone(page);

  await page.fill("#billing_first_name", "Omar");
  await page.fill("#billing_last_name", "Hassan");
  await page.fill("#billing_email", "omar@example.com");
  await page.selectOption("#billing_country", "EG");
  await page.waitForTimeout(1500);
  await page.fill("#billing_address_1", "12 Nile Street");
  await page.fill("#billing_city", "Cairo");
  const state = page.locator("#billing_state");
  if (await state.count()) {
    const options = await state.locator("option").evaluateAll((items) =>
      items.map((item) => ({ value: item.value, text: item.textContent }))
    );
    const cairo = options.find((option) => /cairo/i.test(option.text)) || options.find((o) => o.value);
    if (cairo) await state.selectOption(cairo.value);
  }
  const postcode = page.locator("#billing_postcode");
  if (await postcode.count()) await postcode.fill("11511");

  await pickCountry(page, "eg");
  await typeNumber(page, "1234");

  await page.click("#place_order");
  await page.waitForSelector(
    ".wc-block-components-notice-banner.is-error, .woocommerce-error, .woocommerce-NoticeGroup-checkout",
    { timeout: 30000 }
  );
  await page.waitForTimeout(800);
  await page.evaluate(() => window.scrollTo(0, 0));

  // The error spans the form, the phone field sits at the bottom of the
  // billing column: crop from the error down to the end of that column.
  const clip = await page.evaluate(() => {
    const error =
      document.querySelector(".wc-block-components-notice-banner.is-error") ||
      document.querySelector(".woocommerce-error") ||
      document.querySelector(".woocommerce-NoticeGroup-checkout");
    const column =
      document.querySelector("#customer_details .col-1") ||
      document.querySelector("#customer_details .woocommerce-billing-fields") ||
      document.querySelector("#customer_details");
    if (!error || !column) return null;
    const e = error.getBoundingClientRect();
    const c = column.getBoundingClientRect();
    const left = Math.min(e.left, c.left) + window.scrollX - 16;
    const right = Math.max(e.right, c.right) + window.scrollX + 16;
    const top = e.top + window.scrollY - 4;
    const bottom = c.bottom + window.scrollY + 12;
    return {
      x: Math.round(left),
      y: Math.round(top),
      width: Math.round(right - left),
      height: Math.round(bottom - top),
    };
  });
  if (!clip) throw new Error("Could not find the checkout error for screenshot-3.png");
  await shootClip(page, "screenshot-3.png", clip);
  await context.close();
}

/** Shot 4: the WooCommerce Checkout block with the phone field. */
async function shot4(browser) {
  const { context, page } = await openSite(browser, SITE);
  await page.goto(`${SITE}/checkout/`, { waitUntil: "networkidle" });
  await page.waitForTimeout(2500);

  // A saved billing address is shown as a summary; open it to show the fields.
  const edit = page.locator(".wc-block-components-address-card__edit");
  if ((await edit.count()) && (await edit.first().isVisible())) {
    await edit.first().click();
    await page.waitForTimeout(800);
  }
  await waitForPhone(page, "#billing-phone");

  // Egypt, Cairo: the same example the other screenshots use.
  const country = page.locator("#billing-country");
  if (await country.count()) {
    await country.selectOption("EG");
    await page.waitForTimeout(1500);
  }
  await page.fill("#billing-first_name", "Omar");
  await page.fill("#billing-last_name", "Hassan");
  await page.fill("#billing-address_1", "12 Nile Street");
  await page.fill("#billing-city", "Cairo");
  const blockState = page.locator("#billing-state");
  if (await blockState.count()) {
    const values = await blockState.locator("option").evaluateAll((options) =>
      options.map((option) => ({ value: option.value, text: option.textContent }))
    );
    const cairo = values.find((option) => /cairo/i.test(option.text)) || values.find((o) => o.value);
    if (cairo) await blockState.selectOption(cairo.value);
  }
  const blockPostcode = page.locator("#billing-postcode");
  if (await blockPostcode.count()) await blockPostcode.fill("11511");

  await pickCountry(page, "eg", "#billing-phone");
  await typeNumber(page, "1012345678", "#billing-phone");
  await page.evaluate(() => window.scrollTo(0, 0));

  await shoot(page, "screenshot-4.png", ["#billing-fields"], 16);
  await context.close();
}

/** Shots 5 and 6: the Phone Box screens, cropped to the preview. */
async function shotAdmin(page, name, prepare) {
  await page.goto(`${SITE}/wp-admin/admin.php?page=intelebox-settings`, { waitUntil: "networkidle" });
  if (name === "screenshot-6.png") {
    await page.goto(`${SITE}/wp-admin/admin.php?page=intelebox-appearance`, {
      waitUntil: "networkidle",
    });
  }
  await page.evaluate(() => document.fonts.ready);
  if (prepare) await prepare(page);
  await page.waitForTimeout(500);
  await page.evaluate(() => window.scrollTo(0, 0));
  await shoot(
    page,
    name,
    [".intelebox-admin .intelebox-header", ".intelebox-section:nth-last-of-type(1)"],
    20
  );
}

async function shot5(browser) {
  const { context, page } = await openSite(browser, SITE, { width: 1280, height: 1000 });
  await shotAdmin(page, "screenshot-5.png", async (p) => {
    // Pick three preferred countries without saving, as a site owner would.
    for (const iso of ["eg", "sa", "ae"]) {
      const box = p.locator(
        `[data-picker="preferred"] label[data-iso="${iso}"] input[type="checkbox"]`
      );
      await box.check({ force: true });
    }
    // Picking a country scrolls its list; show the list from the top again.
    await p.evaluate(() => {
      const list = document.querySelector('[data-picker="preferred"] [data-list]');
      if (list) list.scrollTop = 0;
    });
    await p.waitForTimeout(500);
  });
  await context.close();
}

async function shot6(browser) {
  const { context, page } = await openSite(browser, SITE, { width: 1280, height: 1000 });
  await shotAdmin(page, "screenshot-6.png", null);
  await context.close();
}

/** Shot 7: the Arabic (right-to-left) site. */
async function shot7(browser) {
  const { context, page } = await openSite(browser, SITE_AR);
  await page.goto(`${SITE_AR}/contact/`, { waitUntil: "networkidle" });
  await waitForPhone(page);
  await page.fill('input[name="your-name"]', "عمر حسن");
  await page.fill('input[name="your-email"]', "omar@example.com");
  await pickCountry(page, "eg");
  // Leave the number empty: opening the list blurs the field, and a valid
  // number would be rewritten as +20… next to the separate +20 dial code.
  await page.click(".iti__selected-country");
  await page.waitForSelector(".iti__country-selector:not(.iti__hide)");
  await page.waitForTimeout(500);
  await page.evaluate(() => window.scrollTo(0, 0));
  await shoot(page, "screenshot-7.png", ["main h1", "form.wpcf7-form", ".iti__country-selector"], 28);
  await context.close();
}

/** Downscale anything over 1 MB with sips, keeping the 1280 wide look. */
async function shrinkLargeFiles() {
  const files = (await readdir(OUT)).filter((file) => /^screenshot-\d+\.png$/.test(file));
  for (const file of files) {
    const full = path.join(OUT, file);
    let { size } = await stat(full);
    if (size <= MAX_BYTES) continue;
    for (const width of [1200, 1100, 1000, 900, 800, 720]) {
      execFileSync("sips", ["--resampleWidth", String(width), full], { stdio: "ignore" });
      ({ size } = await stat(full));
      if (size <= MAX_BYTES) break;
    }
    console.log(`  downscaled ${file} to ${Math.round(size / 1024)} KB`);
  }
}

/** Shots 8-9: Contact Form 7 with a number, then the code input in its place. */
async function shotOtpForm(browser) {
  const { context, page } = await openSite(browser, SITE_OTP);
  await page.goto(`${SITE_OTP}/contact/`, { waitUntil: "networkidle" });
  await waitForPhone(page);
  await page.fill('input[name="your-name"]', "Omar Hassan");
  await page.fill('input[name="your-email"]', "omar@example.com");
  await pickCountry(page, "eg");
  await typeNumber(page, "1012345678");
  await page.waitForSelector(".intelebox-otp__send:not([disabled])");
  await shoot(page, "screenshot-8.png", ["main h1", "form.wpcf7-form"], 28);

  await page.click(".intelebox-otp__send");
  await page.waitForSelector(".intelebox-otp__code:not([hidden])");
  await page.locator(".intelebox-otp__input").pressSequentially("1234", { delay: 40 });
  await page.waitForTimeout(300);
  await shoot(page, "screenshot-9.png", ["main h1", "form.wpcf7-form"], 28);
  await context.close();
}

/** Shot 10: the Checkout block with a verified billing phone. */
async function shotOtpCheckout(browser) {
  const { context, page } = await openSite(browser, SITE_OTP);
  await page.goto(`${SITE_OTP}/checkout/`, { waitUntil: "networkidle" });
  await waitForPhone(page, "#billing-phone");
  await page.selectOption("#billing-country", "EG").catch(() => {});
  for (const [selector, value] of [
    ["#email", "omar@example.com"],
    ["#billing-first_name", "Omar"],
    ["#billing-last_name", "Hassan"],
    ["#billing-address_1", "12 Nile Street"],
    ["#billing-city", "Cairo"],
  ]) {
    if (await page.locator(selector).count()) await page.fill(selector, value);
  }
  await pickCountry(page, "eg", "#billing-phone");
  await typeNumber(page, "1098765432", "#billing-phone");
  await page.click(".intelebox-otp__send");
  await page.waitForSelector(".intelebox-otp__code:not([hidden])");
  await page.fill(".intelebox-otp__input", "123456");
  await page.click(".intelebox-otp__verify");
  await page.waitForSelector(".intelebox-otp__done:not([hidden])");
  await page.waitForTimeout(400);
  await shoot(page, "screenshot-10.png", ["#billing-fields", ".intelebox-otp"], 24);
  await context.close();
}

/** Shot 11: Phone Box -> OTP, from the title to the Where section. */
async function shotOtpSettings(browser) {
  const { context, page } = await openSite(browser, SITE_OTP);
  await page.goto(`${SITE_OTP}/wp-admin/admin.php?page=intelebox-otp`, { waitUntil: "networkidle" });
  await page.evaluate(() => document.fonts.ready);
  await shoot(
    page,
    "screenshot-11.png",
    [".intelebox-admin .intelebox-header", '[aria-labelledby="intelebox-heading-otp-where"]'],
    24
  );
  await context.close();
}

async function main() {
  const { chromium } = loadPlaywright();
  await mkdir(OUT, { recursive: true });

  const browser = await chromium.launch();
  try {
    console.log("Capturing screenshots…");
    // Screenshot 4 runs before screenshot 3 on purpose: submitting the classic
    // checkout saves the example address to the logged-in admin, after which
    // the Checkout block shows a collapsed summary instead of the fields.
    // INTELEBOX_ONLY_OTP=1 recaptures only the phone verification shots.
    if (!process.env.INTELEBOX_ONLY_OTP) {
      await shot1(browser);
      await shot2(browser);
      await shot4(browser);
      await shot3(browser);
      await shot5(browser);
      await shot6(browser);
      await shot7(browser);
    }
    if (SITE_OTP) {
      await shotOtpForm(browser);
      await shotOtpCheckout(browser);
      await shotOtpSettings(browser);
    }
  } finally {
    await browser.close();
  }

  await shrinkLargeFiles();

  console.log("\nResult:");
  for (const file of (await readdir(OUT)).filter((f) => /^screenshot-\d+\.png$/.test(f)).sort()) {
    const { size } = await stat(path.join(OUT, file));
    console.log(`  ${file}  ${Math.round(size / 1024)} KB`);
  }
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
