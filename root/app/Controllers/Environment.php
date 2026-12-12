<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * GET /environment: the API's base_url(), so a caller can tell which environment it reached. Public, never cached,
 * and says nothing else about the setup.
 */
class Environment extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->response->setHeader('Cache-Control', 'no-store')
            ->setJSON(['base_url' => base_url()]);
    }
}
