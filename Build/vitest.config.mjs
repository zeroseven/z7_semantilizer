import {fileURLToPath} from 'node:url';
import {defineConfig} from 'vitest/config';

const path = relative => fileURLToPath(new URL(relative, import.meta.url));

export default defineConfig({
  root: path('..'),
  resolve: {
    alias: [
      // The import map of the TYPO3 backend provides these modules at runtime
      {find: /^@zeroseven\/semantilizer\/(.*)\.js$/, replacement: path('../Resources/Private/JavaScript/Backend/$1.ts')},
      {find: /^@typo3\/backend\/(.*)\.js$/, replacement: path('../Tests/JavaScript/Stubs/$1.ts')},
    ],
  },
  test: {
    environment: 'happy-dom',
    include: ['Tests/JavaScript/**/*.test.ts'],
    restoreMocks: true,
  },
});
