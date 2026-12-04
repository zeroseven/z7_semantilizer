// Stub of @typo3/backend/action-button/immediate-action.js for tests
export default class ImmediateAction {
  public readonly callback: () => void;

  constructor(callback: () => void) {
    this.callback = callback;
  }
}
