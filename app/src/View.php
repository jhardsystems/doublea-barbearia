<?php
declare(strict_types=1);

namespace DoubleA;

/** Templates PHP simples. Os templates usam e() para escapar todos os dados. */
final class View
{
    /** @param array<string,mixed> $data */
    public static function render(string $template, array $data = [], ?string $layout = 'site'): string
    {
        $content = self::partial($template, $data);
        if ($layout === null) {
            return $content;
        }
        return self::partial('layouts/' . $layout, $data + ['content' => $content]);
    }

    /** @param array<string,mixed> $data */
    public static function partial(string $template, array $data = []): string
    {
        if (!preg_match('~^[a-z0-9/_-]+$~', $template)) {
            throw new \InvalidArgumentException('Template inválido');
        }
        $file = APP_ROOT . '/app/views/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("Template não encontrado: $template");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
