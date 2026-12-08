const { defineConfig } = require("cypress");

module.exports = defineConfig({
  projectId: 'htu9vw',
  allowCypressEnv: false,

  e2e: {
    setupNodeEvents(on, config) {
      // implement node event listeners here
    },
  },
});
