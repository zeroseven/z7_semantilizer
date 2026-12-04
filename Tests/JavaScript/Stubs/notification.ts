// Stub of @typo3/backend/notification.js for tests
import {vi} from 'vitest';

export default {
  notice: vi.fn(),
  info: vi.fn(),
  success: vi.fn(),
  warning: vi.fn(),
  error: vi.fn(),
};
