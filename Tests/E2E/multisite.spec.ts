import {expect, test} from '@playwright/test';
import {ddevExec, headingItem, login, openPageModule, queryValue, seed} from './support';

test('Pages on another domain than the backend are analysed and can be edited', async ({page}, testInfo) => {
  const ids = seed(testInfo);
  const requests: string[] = [];
  page.on('request', request => requests.push(request.url()));

  await login(page);
  const frame = await openPageModule(page, ids.multisitePage);

  await expect(headingItem(frame, 'Second multisite headline').locator('select')).toHaveValue('2');
  await headingItem(frame, 'Second multisite headline').locator('select').selectOption('3');
  await expect.poll(() => queryValue(testInfo, `SELECT header_type FROM tt_content WHERE uid = ${ids.multisiteHeadline}`)).toBe('3');

  // The page is loaded by the backend, not by the browser
  expect(requests.filter(url => url.includes('semantilizer-multisite'))).toEqual([]);
  const preview = requests.find(url => url.includes('/semantilizer/preview'));
  expect(preview).toBeDefined();

  // The endpoint requires a token and never delivers a page that the browser would render on the backend domain
  const fetchPreview = (token: string) => frame.evaluate(async ([url, token]) => {
    const response = await fetch(url, {headers: {'X-Semantilizer': token}});
    return [response.status, response.headers.get('Content-Type'), response.headers.get('X-Content-Type-Options')];
  }, [preview, token]);
  expect((await fetchPreview('invalid'))[0]).toBe(400);
  expect(await fetchPreview('0123456789abcdef0123456789abcdef')).toEqual([200, 'text/plain; charset=utf-8', 'nosniff']);
});

test('Redirects to another port of an allowed host are not followed', async ({page}, testInfo) => {
  const ids = seed(testInfo);
  const requests: string[] = [];
  page.on('request', request => requests.push(request.url()));

  // A service that only listens inside the container, on the host of the second site but on another port
  const secret = 'Internal service ' + testInfo.project.name;
  ddevExec(`mkdir -p /tmp/semantilizer-other-port && echo "<html><body><h1>${secret}</h1></body></html>" > /tmp/semantilizer-other-port/index.html`);
  ddevExec('setsid php -S 127.0.0.1:8765 -t /tmp/semantilizer-other-port > /dev/null 2>&1 < /dev/null &');

  try {
    await expect.poll(() => ddevExec(`curl -s ${ids.otherPortUrl} || true`)).toContain(secret);

    await login(page);
    const frame = await openPageModule(page, ids.multisitePage);
    const preview = new URL(requests.find(url => url.includes('/semantilizer/preview')));
    preview.searchParams.set('page', String(ids.otherPortPage));

    // The page of type "Link" redirects to the service. The backend must not deliver its content.
    const [status, body] = await frame.evaluate(async url => {
      const response = await fetch(url, {headers: {'X-Semantilizer': '0123456789abcdef0123456789abcdef'}});
      return [response.status, await response.text()];
    }, preview.toString());

    expect(body).not.toContain(secret);
    expect(status).toBe(502);
  } finally {
    ddevExec('pkill -f "[p]hp -S 127.0.0.1:8765" || true');
  }
});
