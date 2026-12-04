import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import AjaxDataHandler from '@typo3/backend/ajax-data-handler.js';
import {Semantilizer} from '@zeroseven/semantilizer/Semantilizer.js';

const forgedToken = 'ffffffffffffffffffffffffffffffff';

interface Request {
  url: string;
  headers: { [name: string]: string };
}

/**
 * Replaces XMLHttpRequest. The response is built from the request, so the page can echo the token like the
 * headline ViewHelpers do.
 */
function fakePreview(render: (request: Request) => string): Request[] {
  const requests: Request[] = [];

  class FakeXMLHttpRequest {
    public readyState = 0;
    public status = 0;
    public responseText = '';
    public onreadystatechange: () => void = null;
    private request: Request = {url: '', headers: {}};

    open(method: string, url: string): void {
      this.request.url = url;
    }

    setRequestHeader(name: string, value: string): void {
      this.request.headers[name] = value;
    }

    send(): void {
      requests.push(this.request);
      this.responseText = render(this.request);
      this.readyState = 4;
      this.status = 200;
      setTimeout(() => this.onreadystatechange && this.onreadystatechange(), 0);
    }
  }

  vi.stubGlobal('XMLHttpRequest', FakeXMLHttpRequest);

  return requests;
}

const attribute = (data: object): string => JSON.stringify(data).replace(/'/g, '&#39;');

function page(token: string): string {
  return `<html><body>
    <main id="content">
      <h1 data-semantilizer='${attribute({table: 'tt_content', uid: 10, field: 'header_type', token})}'>Main headline</h1>
      <h3 data-semantilizer='${attribute({table: 'tt_content', uid: 11, field: 'header_type', token})}'>Skipped level</h3>
      <h3 data-semantilizer='${attribute({table: 'be_users', uid: 7, field: 'admin'})}'>Forged without token</h3>
      <h3 data-semantilizer='${attribute({table: 'pages', uid: 3, field: 'hidden', token: forgedToken})}'>Forged with other token</h3>
      <h3 data-semantilizer='${attribute({table: 'sys_template][1]=edit&overrideVals[sys_template][constants]=x&x', uid: 1, field: 'header_type', token})}'>Forged table</h3>
    </main>
    <div data-typo3-role="typo3-adminPanel"><h2>Admin panel</h2></div>
  </body></html>`;
}

async function createSemantilizer(): Promise<Semantilizer> {
  const semantilizer = new Semantilizer('/?id=1', 'semantilizer', '#content');
  await vi.waitFor(() => expect(semantilizer.headlines.length).toBeGreaterThan(0));

  return semantilizer;
}

describe('Semantilizer', () => {
  let requests: Request[];

  beforeEach(() => {
    document.body.innerHTML = '<div id="semantilizer"></div>';
    window.TYPO3 = {lang: {}, settings: {FormEngine: {moduleUrl: '/typo3/record/edit?token=route-token'}}};
    window.list_frame = window;
    localStorage.setItem('semantilizer-notification', '0');
    requests = fakePreview(request => page(request.headers['X-Semantilizer']));
  });

  afterEach(() => {
    vi.unstubAllGlobals();
    vi.mocked(AjaxDataHandler.process).mockClear();
  });

  it('sends a new random token with every preview request', async () => {
    const semantilizer = await createSemantilizer();
    semantilizer.refresh();
    await vi.waitFor(() => expect(requests).toHaveLength(2));

    const tokens = requests.map(request => request.headers['X-Semantilizer']);
    tokens.forEach(token => expect(token).toMatch(/^[a-f0-9]{32}$/));
    expect(tokens[0]).not.toBe(tokens[1]);
  });

  it('reads the headings of the content and ignores the admin panel', async () => {
    const semantilizer = await createSemantilizer();

    expect(semantilizer.headlines.map(headline => headline.text)).toEqual([
      'Main headline', 'Skipped level', 'Forged without token', 'Forged with other token', 'Forged table',
    ]);
  });

  it('only allows editing headings issued for the current request', async () => {
    const semantilizer = await createSemantilizer();

    expect(semantilizer.headlines.map(headline => !!headline.isEditableType())).toEqual([true, true, false, false, false]);
    expect(semantilizer.headlines.map(headline => headline.getEditUrl())).toEqual([
      '/typo3/record/edit?token=route-token&edit[tt_content][10]=edit&returnUrl=%2F',
      '/typo3/record/edit?token=route-token&edit[tt_content][11]=edit&returnUrl=%2F',
      null,
      null,
      null,
    ]);
  });

  it('renders forged headings without level select and edit link', async () => {
    await createSemantilizer();
    await vi.waitFor(() => expect(document.querySelectorAll('.semantilizer__list li')).toHaveLength(5));

    const items = Array.from(document.querySelectorAll('.semantilizer__list li'));
    expect(items.map(item => [!!item.querySelector('select'), !!item.querySelector('a')])).toEqual([
      [true, true], [true, true], [false, false], [false, false], [false, false],
    ]);
  });

  it('only stores fixes of trusted edit targets', async () => {
    const semantilizer = await createSemantilizer();

    semantilizer.issues.forEach(issue => issue.fix(false));
    semantilizer.headlines.forEach(headline => headline.type = 2);
    semantilizer.update();

    expect(AjaxDataHandler.process).toHaveBeenCalledTimes(1);
    expect(AjaxDataHandler.process).toHaveBeenCalledWith({data: {tt_content: {10: {header_type: 2}, 11: {header_type: 2}}}});
  });
});
