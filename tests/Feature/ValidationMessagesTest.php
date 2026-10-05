<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Cada regla de validación que usa el sistema debe tener su mensaje en español; si falta, el usuario
 * vería el código ("validation.after_or_equal") en lugar de un aviso comprensible.
 */
class ValidationMessagesTest extends TestCase
{
    public static function rules(): array
    {
        $rules = [
            'accepted', 'after', 'after_or_equal', 'before', 'before_or_equal', 'boolean', 'date', 'date_format', 'different',
            'digits', 'digits_between', 'email', 'exists', 'file', 'image', 'in', 'integer', 'max', 'mimes', 'min', 'numeric',
            'regex', 'required', 'required_if', 'string', 'unique', 'uploaded',
        ];

        return array_combine($rules, array_map(fn (string $rule) => [$rule], $rules));
    }

    #[DataProvider('rules')]
    public function test_the_rule_has_a_spanish_message(string $rule): void
    {
        $this->assertTrue(Lang::has("validation.{$rule}", 'es'), "Falta el mensaje en español de la regla «{$rule}».");
    }
}
