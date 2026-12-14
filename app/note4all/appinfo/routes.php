<?php

declare(strict_types=1);

return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
		['name' => 'page#asset', 'url' => '/web/{path}', 'verb' => 'GET',
			'requirements' => ['path' => '.*'], 'defaults' => ['path' => '']],
	],
];
