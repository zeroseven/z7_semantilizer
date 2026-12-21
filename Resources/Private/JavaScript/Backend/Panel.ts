import {Translation} from "@zeroseven/semantilizer/Translation.js";

export type PanelState = 'loading' | 'empty' | 'success' | 'warning' | 'error';

/**
 * The collapsible frame around the overview. It is collapsed by default, opens itself as soon as there is a problem and
 * shows the result in its summary. It never closes itself, so the structure does not disappear while someone works on it.
 */
export class Panel {
  private readonly element: HTMLDetailsElement | null;
  private readonly status: HTMLElement | null;
  private state: PanelState;

  constructor(content: HTMLElement) {
    this.element = content.closest('details');
    this.status = this.element && this.element.querySelector('.semantilizer-panel__status');

    this.setState('loading');
  }

  public setState(state: PanelState, issueCount?: number): void {
    const hasChanged = state !== this.state;
    this.state = state;

    if (!this.element) {
      return;
    }

    this.element.dataset.state = state;

    if (this.status) {
      this.status.textContent = Translation.translate('overview.status.' + state) + (issueCount ? ': ' + issueCount : '');
    }

    // Only open on a change, to respect if the user has closed the overview of a page with known problems
    if (hasChanged && (state === 'warning' || state === 'error')) {
      this.element.open = true;
    }
  }
}
