describe('Auth smoke tests', () => {
  it('loads login page', () => {
    cy.visit('/LAN/login.php');
    cy.contains('Login').should('exist');
  });
});
