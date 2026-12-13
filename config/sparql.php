<?php

return [
    'endpoint' => rtrim(env('SPARQL_ENDPOINT', 'http://fuseki:3030/ds'), '/'),
    'username' => env('SPARQL_USERNAME', 'admin'),
    'password' => env('SPARQL_PASSWORD'),
];
