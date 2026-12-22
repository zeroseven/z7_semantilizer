import {describe, expect, it, vi} from 'vitest';
import {EditConfiguration} from '@zeroseven/semantilizer/EditConfiguration.js';

const token = '0123456789abcdef0123456789abcdef';

function heading(data: object | string): HTMLElement {
  const element = document.createElement('h2');
  element.dataset.semantilizer = typeof data === 'string' ? data : JSON.stringify(data);

  return element;
}

describe('EditConfiguration', () => {
  it('accepts an edit target that carries the token of the current request', () => {
    const edit = new EditConfiguration(heading({table: 'tt_content', uid: 11, field: 'header_type', token}), token);

    expect([edit.table, edit.uid, edit.field]).toEqual(['tt_content', 11, 'header_type']);
  });

  it.each([
    ['without token', {table: 'be_users', uid: 7, field: 'admin'}, token],
    ['with the legacy value "true"', {table: 'be_users', uid: 7, field: 'admin', token: 'true'}, token],
    ['with the token of another request', {table: 'pages', uid: 3, field: 'hidden', token: 'ffffffffffffffffffffffffffffffff'}, token],
    ['if no request token exists', {table: 'pages', uid: 3, field: 'hidden', token}, undefined],
    ['if the request token is empty', {table: 'pages', uid: 3, field: 'hidden', token: ''}, ''],
  ])('ignores an edit target %s', (_, data, requestToken) => {
    const edit = new EditConfiguration(heading(data), requestToken);

    expect([edit.table, edit.uid, edit.field]).toEqual(['', 0, '']);
  });

  it.each([
    ['table', {table: 'tt_content][7]=edit&edit[be_users][1]=edit&x[', uid: 7, field: 'header_type', token}],
    ['table', {table: '1tt_content', uid: 7, field: 'header_type', token}],
    ['field', {table: 'tt_content', uid: 7, field: 'header_type&overrideVals[be_users][admin]=1', token}],
  ])('ignores an invalid %s name even with a valid token', (name, data) => {
    const edit = new EditConfiguration(heading(data), token);

    expect(name === 'table' ? [edit.table, edit.uid] : edit.field).toEqual(name === 'table' ? ['', 0] : '');
  });

  it('keeps the relations of headings without edit target', () => {
    const edit = new EditConfiguration(heading({relationId: 'r1', relatedTo: 'r0'}), token);

    expect([edit.relationId, edit.relatedTo, edit.table]).toEqual(['r1', 'r0', '']);
  });

  it('ignores invalid JSON', () => {
    vi.spyOn(console, 'log').mockImplementation(() => undefined);
    const edit = new EditConfiguration(heading('{invalid'), token);

    expect([edit.table, edit.uid, edit.field]).toEqual(['', 0, '']);
  });
});
