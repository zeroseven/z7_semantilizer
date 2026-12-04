/**
 * Type declarations for the parts of the TYPO3 backend API that the Semantilizer uses.
 * They cover TYPO3 12.4, 13.4 and 14.3. The modules are resolved by the import map of the backend at runtime.
 */

declare module '@typo3/backend/icons.js' {
  const Icons: {
    sizes: { small: string; default: string; medium: string; large: string; mega: string };
    getIcon(identifier: string, size: string, overlayIdentifier?: string | null, state?: string, markupIdentifier?: string): Promise<string>;
  };
  export default Icons;
}

declare module '@typo3/backend/action-button/immediate-action.js' {
  export default class ImmediateAction {
    constructor(callback: () => void);
  }
}

declare module '@typo3/backend/notification.js' {
  interface NotificationButton {
    label: string;
    action: unknown;
  }

  type Show = (title: string, message?: string, duration?: number, actions?: NotificationButton[]) => void;

  const Notification: {
    notice: Show;
    info: Show;
    success: Show;
    warning: Show;
    error: Show;
  };
  export default Notification;
}

declare module '@typo3/backend/ajax-data-handler/response-interface.js' {
  export default interface ResponseInterface {
    hasErrors: boolean;
    messages: { title: string; message: string; severity: number }[];
  }
}

declare module '@typo3/backend/ajax-data-handler.js' {
  import ResponseInterface from '@typo3/backend/ajax-data-handler/response-interface.js';

  const AjaxDataHandler: {
    process(parameters: string | object, eventDict?: object): Promise<ResponseInterface>;
  };
  export default AjaxDataHandler;
}

interface Typo3BackendGlobal {
  lang: { [key: string]: string };
  settings: { FormEngine: { moduleUrl: string }; [key: string]: any };
  Notification?: unknown;
  [key: string]: any;
}

interface Window {
  TYPO3: Typo3BackendGlobal;
  list_frame: Window;
}
