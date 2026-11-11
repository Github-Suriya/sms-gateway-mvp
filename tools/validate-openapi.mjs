import SwaggerParser from '@apidevtools/swagger-parser';
await SwaggerParser.validate(new URL('../doc/OPENAPI.yaml', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1'));
console.log('OpenAPI 3.0 schema and references are valid.');
