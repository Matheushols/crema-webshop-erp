// Every write needs the CSRF handshake. The page does it, so that "Execute" just works.
async function withCsrfToken(request) {
  const isWrite = !['GET', 'HEAD'].includes((request.method || 'GET').toUpperCase());

  if (!isWrite || request.headers['x-csrf-token'] || !request.headers.Authorization) {
    return request;
  }

  // Asks a service that no order uses, so that a counted failure mode is not spent here.
  const response = await fetch('/sap/opu/odata/sap/API_PRODUCT_SRV/A_Product?$top=1', {
    headers: { Authorization: request.headers.Authorization, 'x-csrf-token': 'Fetch' },
  });
  const token = response.headers.get('x-csrf-token');

  if (response.ok && token) {
    request.headers['x-csrf-token'] = token;
  }

  return request;
}

window.ui = SwaggerUIBundle({
  url: 'openapi.json',
  dom_id: '#swagger-ui',
  deepLinking: true,
  displayRequestDuration: true,
  tryItOutEnabled: true,
  defaultModelsExpandDepth: -1,
  docExpansion: 'list',
  validatorUrl: null,
  requestInterceptor: withCsrfToken,
});
