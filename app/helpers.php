<?php
declare(strict_types=1);

use DoubleA\BookingService;
use DoubleA\Clock;
use DoubleA\Env;

/** Escapa texto para HTML. Usar SEMPRE ao mostrar dados. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/** Caminho base (vazio se o site estiver na raiz do domínio). */
function base_path(): string
{
    static $base;
    if ($base === null) {
        $base = rtrim((string) Env::get('APP_BASE_PATH', ''), '/');
    }
    return $base;
}

function url(string $path = '/', array $query = []): string
{
    $u = base_path() . '/' . ltrim($path, '/');
    if ($query !== []) {
        $u .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
    return $u;
}

function absolute_url(string $path = '/'): string
{
    $app = rtrim((string) Env::get('APP_URL', ''), '/');
    return $app . url($path);
}

/** URL de um ficheiro estático com versão (para cache longa). */
function asset(string $path): string
{
    $rel = 'assets/' . ltrim($path, '/');
    $file = APP_ROOT . '/public/' . $rel;
    if (!is_file($file)) {
        // Na HostGator a pasta pública fica fora de APP_ROOT: usa a raiz do site.
        $docRoot = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
        $file = $docRoot . '/' . $rel;
    }
    $v = is_file($file) ? substr(md5((string) filemtime($file)), 0, 8) : '0';
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function money(int $cents, bool $from = false): string
{
    return ($from ? 'desde ' : '') . BookingService::formatPrice($cents);
}

function duration(int $minutes): string
{
    return BookingService::formatDuration($minutes);
}

/** Texto configurado, ou um marcador visível de conteúdo provisório. */
function value_or_placeholder(string $value, string $placeholder = 'A definir'): string
{
    if (trim($value) !== '') {
        return nl2br(e($value), false);
    }
    return '<span class="tbd">' . e($placeholder) . '</span>';
}

/** A localização (morada, localidade, mapa) está ligada no painel? */
function show_location(\DoubleA\Settings $s): bool
{
    return $s->bool('show_location');
}

/** A app instalável e os avisos estão ligados? (desligados só na demonstração estática do GitHub Pages) */
function pwa_enabled(): bool
{
    return Env::get('PWA_ENABLED', 'true') !== 'false';
}

/** Morada completa (vazia enquanto a rua não estiver configurada). */
function business_address(\DoubleA\Settings $s): string
{
    if (trim($s->get('address_line')) === '') {
        return '';
    }
    return trim($s->get('address_line') . "\n" . trim($s->get('postal_code') . ' ' . $s->get('city')));
}

const PT_WEEKDAYS =[1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 7 => 'Domingo'];
const PT_WEEKDAYS_SHORT = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 7 => 'dom'];
const PT_MONTHS = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

/** "terça-feira, 2 de dezembro de 2026" a partir de uma data/hora local. */
function pt_long_date(DateTimeInterface $d, bool $withYear = true): string
{
    $wd = (int) $d->format('N');
    $name = mb_strtolower(PT_WEEKDAYS[$wd]) . ($wd <= 5 ? '-feira' : '');
    $s = $name . ', ' . $d->format('j') . ' de ' . PT_MONTHS[(int) $d->format('n')];
    return $withYear ? $s . ' de ' . $d->format('Y') : $s;
}

function pt_short_date(DateTimeInterface $d): string
{
    return PT_WEEKDAYS_SHORT[(int) $d->format('N')] . ', ' . $d->format('j') . ' ' . mb_substr(PT_MONTHS[(int) $d->format('n')], 0, 3);
}

function local_time(string $utcDb): string
{
    return Clock::toLocal($utcDb)->format('H:i');
}

/**
 * <picture> responsivo (AVIF, WebP, JPEG) a partir das imagens geradas por tools/build-images.mjs.
 */
function picture(string $name, string $alt, string $sizes = '100vw', string $class = '', bool $eager = false): string
{
    static $manifest;
    $manifest ??= is_file(APP_ROOT . '/app/images.php') ? require APP_ROOT . '/app/images.php' : [];
    $m = $manifest[$name] ?? null;
    if ($m === null) {
        return '';
    }
    $srcset = static fn (string $ext) => implode(', ', array_map(
        static fn (int $w) => url("assets/img/{$name}-{$w}.{$ext}") . " {$w}w",
        $m['sizes']
    ));
    $fw = (int) ($m['fallback'] ?? 800);
    $h = (int) round($fw * $m['height'] / $m['width']);
    return '<picture' . ($class !== '' ? ' class="' . e($class) . '"' : '') . '>'
        . '<source type="image/avif" srcset="' . e($srcset('avif')) . '" sizes="' . e($sizes) . '">'
        . '<source type="image/webp" srcset="' . e($srcset('webp')) . '" sizes="' . e($sizes) . '">'
        . '<img src="' . e(url("assets/img/{$name}-{$fw}.jpg")) . '" width="' . $fw . '" height="' . $h . '" alt="' . e($alt) . '"'
        . ($eager ? ' fetchpriority="high"' : ' loading="lazy"') . ' decoding="async">'
        . '</picture>';
}

function client_ip(): string
{
    if (Env::bool('TRUST_PROXY') && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $first = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            return $first;
        }
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/** Escreve no registo da aplicação (storage/logs/app.log), sem dados pessoais. */
function app_log(string $level, string $message, array $context = []): void
{
    $line = sprintf("[%s] %s: %s %s\n", gmdate('c'), strtoupper($level), $message, $context ? json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '');
    @file_put_contents(APP_ROOT . '/storage/logs/app.log', $line, FILE_APPEND | LOCK_EX);
}
