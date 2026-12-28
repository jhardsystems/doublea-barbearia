<?php
declare(strict_types=1);

namespace DoubleA\Controllers;

use DoubleA\App;
use DoubleA\Csrf;
use DoubleA\HttpException;
use DoubleA\View;

abstract class Controller
{
    public function __construct(protected App $app)
    {
    }

    /** @param array<string,mixed> $data */
    protected function view(string $template, array $data = [], ?string $layout = 'site', int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo View::render($template, $data + ['app' => $this->app, 'settings' => $this->app->settings], $layout);
    }

    protected function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    protected function redirect(string $path, int $status = 303): void
    {
        header('Location: ' . url($path), true, $status);
    }

    /** Corpo JSON do pedido, ou null se não for JSON válido. @return array<string,mixed>|null */
    protected function jsonBody(): ?array
    {
        if (!str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
            return null;
        }
        $in = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true, 8);
        return is_array($in) ? $in : null;
    }

    protected function requireCsrf(): void
    {
        $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!Csrf::check(is_string($token) ? $token : null)) {
            throw new HttpException(419);
        }
    }

    protected function query(string $key, string $default = ''): string
    {
        $v = $_GET[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    protected function post(string $key, string $default = ''): string
    {
        $v = $_POST[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }
}
