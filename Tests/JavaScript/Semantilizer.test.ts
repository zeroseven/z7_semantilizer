import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import AjaxDataHandler from '@typo3/backend/ajax-data-handler.js';
import TYPO3Notification from '@typo3/backend/notification.js';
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
function fakePreview(render: (request: Request) => string, status = () => 200): Request[] {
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
      this.status = status();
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

  it('reloads the overview after a content element has been moved and saved', async () => {
    const semantilizer = await createSemantilizer();
    const token = semantilizer.token;
    const process = (payload: object) => document.dispatchEvent(new CustomEvent('typo3:datahandler:process', {detail: {payload}}));

    process({component: 'datahandler', action: 'delete', hasErrors: false});
    process({component: 'dragdrop', action: 'move', hasErrors: true});
    expect(semantilizer.token).toBe(token);

    process({component: 'dragdrop', action: 'move', hasErrors: false});
    expect(semantilizer.token).not.toBe(token);
  });
});

describe('Collapsible overview', () => {
  let content: string;
  let status: number;

  const panel = () => document.querySelector('details');
  const statusText = () => document.querySelector('.semantilizer-panel__status').textContent;
  const valid = '<h1>Main headline</h1><h2>Second level</h2>';
  const invalid = '<h1>Main headline</h1><h3>Skipped level</h3>';

  async function load(html: string): Promise<Semantilizer> {
    content = html;
    const semantilizer = new Semantilizer('/?id=1', 'semantilizer', 'body');
    await vi.waitFor(() => expect(panel().dataset.state).not.toBe('loading'));

    return semantilizer;
  }

  async function reload(semantilizer: Semantilizer, html: string): Promise<void> {
    content = html;
    const token = semantilizer.token;
    semantilizer.refresh();
    expect(semantilizer.token).not.toBe(token);
    await vi.waitFor(() => expect(semantilizer.headlines.length).toBeGreaterThan(0));
  }

  beforeEach(() => {
    document.body.innerHTML = '<details><summary><span class="semantilizer-panel__status"></span></summary><div id="semantilizer"></div></details>';
    window.TYPO3 = {lang: {}, settings: {FormEngine: {moduleUrl: ''}}};
    localStorage.setItem('semantilizer-notification', '0');
    status = 200;
    fakePreview(() => `<html><body>${content}</body></html>`, () => status);
  });

  afterEach(() => vi.unstubAllGlobals());

  it('shows the loading state until the page is analysed', () => {
    content = valid;
    new Semantilizer('/?id=1', 'semantilizer', 'body');

    expect(panel().dataset.state).toBe('loading');
    expect(panel().open).toBe(false);
  });

  it('stays closed if the structure is valid', async () => {
    await load(valid);

    expect(panel().dataset.state).toBe('success');
    expect(panel().open).toBe(false);
  });

  it('stays closed on pages without headlines', async () => {
    await load('<p>Text</p>');

    expect(panel().dataset.state).toBe('empty');
    expect(panel().open).toBe(false);
  });

  it('stays closed and shows the number of affected headlines if there are issues', async () => {
    await load(invalid);

    expect(panel().dataset.state).toBe('warning');
    expect(panel().open).toBe(false);
    expect(statusText()).toBe('overview.status.warning: 1');
  });

  it('stays closed if the page could not be loaded', async () => {
    status = 500;
    await load(valid);

    expect(panel().dataset.state).toBe('error');
    expect(panel().open).toBe(false);
  });

  it('keeps the state chosen by the user if the result changes', async () => {
    const semantilizer = await load(valid);

    await reload(semantilizer, invalid);
    expect(panel().dataset.state).toBe('warning');
    expect(panel().open).toBe(false);

    panel().open = true;
    await reload(semantilizer, valid);
    expect(panel().dataset.state).toBe('success');
    expect(panel().open).toBe(true);
  });
});

describe('Notifications', () => {
  const key = 'semantilizer-notification';

  async function load(): Promise<void> {
    const semantilizer = new Semantilizer('/?id=1', 'semantilizer', 'body');
    await vi.waitFor(() => expect(semantilizer.issues.length).toBeGreaterThan(0));
  }

  beforeEach(() => {
    document.body.innerHTML = '<div id="semantilizer"></div>';
    window.TYPO3 = {lang: {}, settings: {FormEngine: {moduleUrl: ''}}};
    vi.mocked(TYPO3Notification.warning).mockClear();
    fakePreview(() => '<html><body><h1>Main headline</h1><h3>Skipped level</h3></body></html>');
  });

  afterEach(() => {
    vi.unstubAllGlobals();
    localStorage.removeItem(key);
  });

  it('are shown by default if the user has not chosen anything yet', async () => {
    localStorage.removeItem(key);
    await load();

    expect(localStorage.getItem(key)).toBe('1');
    expect(TYPO3Notification.warning).toHaveBeenCalledTimes(1);
  });

  it('are not shown if the user has switched them off', async () => {
    localStorage.setItem(key, '0');
    await load();

    expect(localStorage.getItem(key)).toBe('0');
    expect(TYPO3Notification.warning).not.toHaveBeenCalled();
  });
});
