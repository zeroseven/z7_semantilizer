// Stub of @typo3/backend/ajax-data-handler/response-interface.js for tests (only a type at runtime)
export default interface ResponseInterface {
  hasErrors: boolean;
  messages: { title: string; message: string; severity: number }[];
}
