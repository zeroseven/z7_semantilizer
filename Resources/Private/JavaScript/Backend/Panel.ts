import {Translation} from "@zeroseven/semantilizer/Translation.js";

export type PanelState = 'loading' | 'empty' | 'success' | 'warning' | 'error';

/**
 * The collapsible frame around the overview. It shows the result in its summary and never opens or closes itself, because
 * the headlines are loaded asynchronously and a panel that changes its height afterwards would shift the page content.
 */
export class Panel {
  private readonly element: HTMLDetailsElement | null;
  private readonly status: HTMLElement | null;

  constructor(content: HTMLElement) {
    this.element = content.closest('details');
    this.status = this.element && this.element.querySelector('.semantilizer-panel__status');

    this.setState('loading');
  }

  public setState(state: PanelState, issueCount?: number): void {
    if (!this.element) {
      return;
    }

    this.element.dataset.state = state;

    if (this.status) {
      this.status.textContent = Translation.translate('overview.status.' + state) + (issueCount ? ': ' + issueCount : '');
    }
  }
}
