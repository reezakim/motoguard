<?php

declare(strict_types=1);

namespace MotoGuard\Http;

/** Render template PHP di templates/ dengan layout opsional. Output di-escape via e() di template. */
final class View
{
    public function __construct(private string $dir) {}

    /** @param array<string, mixed> $vars */
    public function render(string $template, array $vars = [], ?string $layout = 'layout'): string
    {
        $content = $this->capture($template, $vars);
        if ($layout === null) {
            return $content;
        }

        return $this->capture($layout, $vars + ['content' => $content]);
    }

    /** @param array<string, mixed> $vars */
    private function capture(string $template, array $vars): string
    {
        $file = $this->dir . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('Template tidak ada: ' . $template);
        }
        extract($vars, EXTR_SKIP);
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
