import {Cast} from "@zeroseven/semantilizer/Cast.js";

export class EditConfiguration {
  public table: string;
  public uid: number;
  public field: string;
  public relationId: string;
  public relatedTo: string;

  constructor(node: HTMLElement, token?: string) {
    let editConfigData = {} as { [index: string]: string | number };

    if (node.dataset.semantilizer) {
      try {
        editConfigData = JSON.parse(node.dataset.semantilizer);
      } catch (e) {
        typeof console.log === 'function' && console.log(e, 1640904719);
      }
    }

    // Only accept edit targets that the server issued (and checked) for this very request. The token is created per
    // request by the backend module and unknown to content authors, so edit targets forged in the page content are ignored.
    const trusted = !!token && editConfigData['token'] === token;
    const identifier = /^[a-z][a-z0-9_]*$/i;

    this.table = trusted && identifier.test(Cast.string(editConfigData['table'])) ? Cast.string(editConfigData['table']) : '';
    this.uid = this.table ? (Cast.integer(editConfigData['uid']) || 0) : 0;
    this.field = this.table && identifier.test(Cast.string(editConfigData['field'])) ? Cast.string(editConfigData['field']) : '';
    this.relationId = Cast.string(editConfigData['relationId']);
    this.relatedTo = Cast.string(editConfigData['relatedTo']);
  }
}
