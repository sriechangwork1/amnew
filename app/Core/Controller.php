<?php

declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    /** @param array<string, mixed> $data */
    protected function view(string $template, array $data = []): void
    {
        View::render($template, $data);
    }

    protected function input(string $key, string $default = ''): string
    {
        $value = $_POST[$key] ?? $_GET[$key] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }

    /** A real Y-m-d date, or null. */
    protected function dateOrNull(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value ? $value : null;
    }

    /** Times of the chosen period replace whatever the form sent; "custom" or nothing keeps the sent times. */
    protected function applyPeriod(string $startField, string $endField): ?array
    {
        $period = config('periods')[$this->input('period')] ?? null;
        if ($period !== null) {
            [$_POST[$startField], $_POST[$endField]] = $period['time'];
        }
        return $period;
    }

    /** @return array<string, mixed> */
    protected function oldInput(): array
    {
        return $_POST;
    }

    /** Store input and errors, then redirect back (form re-fill on next GET). */
    protected function backWithErrors(string $path, array $errors): never
    {
        Session::put('_old', array_diff_key($_POST, ['_token' => 1, 'password' => 1]));
        Session::put('_errors', $errors);
        redirect($path);
    }

    /** @param array<string, mixed> $data */
    protected function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }
}
