const { defineConfig } = require("cypress");

module.exports = defineConfig({
  projectId: 'cgnoje',
  pageLoadTimeout: 120000,
  e2e: {
    setupNodeEvents(on, config) {
      // implement node event listeners here
    },
  },
});
