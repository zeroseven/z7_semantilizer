// Stub of @typo3/backend/ajax-data-handler.js for tests
import {vi} from 'vitest';

export default {
  process: vi.fn((parameters: object) => Promise.resolve({hasErrors: false, messages: []})),
};
