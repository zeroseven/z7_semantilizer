// Stub of @typo3/backend/icons.js for tests
export default {
  sizes: {small: 'small', default: 'default', medium: 'medium', large: 'large', mega: 'mega'},
  getIcon: (identifier: string): Promise<string> => Promise.resolve(`<span data-identifier="${identifier}"></span>`),
};
