<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Rule syntax: 'required|string|max:255|integer|min:1|in:a,b|date|time|regex:/pattern/'
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules
     */
    public function __construct(private readonly array $data, private readonly array $rules)
    {
        foreach ($rules as $field => $ruleString) {
            $this->validateField($field, $ruleString);
        }
    }

    public static function make(array $data, array $rules): self
    {
        return new self($data, $rules);
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function first(): string
    {
        return $this->errors === [] ? '' : reset($this->errors);
    }

    private function validateField(string $field, string $ruleString): void
    {
        $value = $this->data[$field] ?? null;
        $value = is_string($value) ? trim($value) : $value;
        $isEmpty = $value === null || $value === '';

        foreach (explode('|', $ruleString) as $rule) {
            [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);

            if ($name === 'required') {
                if ($isEmpty) {
                    $this->errors[$field] = 'กรุณากรอกข้อมูลในช่องนี้';
                    return;
                }
                continue;
            }
            if ($isEmpty) {
                continue; // optional field: remaining rules skipped
            }

            $error = match ($name) {
                'string'  => is_string($value) ? null : 'ข้อมูลต้องเป็นข้อความ',
                'max'     => mb_strlen((string) $value) <= (int) $arg ? null : "ความยาวต้องไม่เกิน {$arg} ตัวอักษร",
                'min'     => mb_strlen((string) $value) >= (int) $arg ? null : "ความยาวต้องอย่างน้อย {$arg} ตัวอักษร",
                'integer' => filter_var($value, FILTER_VALIDATE_INT) !== false ? null : 'ต้องเป็นจำนวนเต็ม',
                'gte'     => (int) $value >= (int) $arg ? null : "ต้องมีค่าไม่น้อยกว่า {$arg}",
                'lte'     => (int) $value <= (int) $arg ? null : "ต้องมีค่าไม่เกิน {$arg}",
                'in'      => in_array((string) $value, explode(',', (string) $arg), true) ? null : 'ค่าที่เลือกไม่ถูกต้อง',
                'date'    => $this->isDate((string) $value) ? null : 'รูปแบบวันที่ไม่ถูกต้อง',
                'time'    => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $value) === 1 ? null : 'รูปแบบเวลาไม่ถูกต้อง',
                'regex'   => preg_match((string) $arg, (string) $value) === 1 ? null : 'รูปแบบข้อมูลไม่ถูกต้อง',
                default   => null,
            };

            if ($error !== null) {
                $this->errors[$field] = $error;
                return;
            }
        }
    }

    private function isDate(string $value): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value;
    }
}
