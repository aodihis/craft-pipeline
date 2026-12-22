<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\AgentField;
use Illuminate\Validation\Rules\In;

it('builds validation rules with bounds, enum, optionality and array item types', function (): void {
    $stringField = AgentField::from('title', [
        'type' => 'string',
        'minLength' => 3,
        'maxLength' => 50,
        'description' => 'Headline',
        'enum' => ['news', 'blog'],
    ]);

    $numberField = AgentField::from('score', [
        'type' => 'number',
        'required' => false,
        'min' => 0.5,
        'max' => 9.5,
    ]);

    $intField = AgentField::from('count', [
        'type' => 'integer',
        'min' => 1.5,
        'max' => 10,
    ]);

    $arrayField = AgentField::from('tags', [
        'type' => 'array',
        'items' => 'integer',
        'min' => 1,
        'max' => 5,
    ]);

    $fallbackArray = AgentField::from('misc', [
        'type' => 'array',
        'items' => 'object',
    ]);

    $stringRules = $stringField->validationRules('title');

    expect($stringField->description())
        ->toBe('Headline')
        ->and($stringRules['title'])
        ->toHaveCount(5)
        ->and($stringRules['title'][0])
        ->toBe('required')
        ->and($stringRules['title'][1])
        ->toBe('string')
        ->and($stringRules['title'][2])
        ->toBe('min:3')
        ->and($stringRules['title'][3])
        ->toBe('max:50')
        ->and($stringRules['title'][4])
        ->toBeInstanceOf(In::class)
        ->and($numberField->validationRules('score'))
        ->toBe(['score' => ['nullable', 'numeric:strict', 'min:0.5', 'max:9.5']])
        ->and($intField->min())
        ->toBeNull()
        ->and($intField->max())
        ->toBe(10)
        ->and($arrayField->validationRules('tags'))
        ->toBe([
            'tags' => ['required', 'list', 'min:1', 'max:5'],
            'tags.*' => ['integer:strict'],
        ])
        ->and($fallbackArray->itemType())
        ->toBe('string');
});

it('rejects unnamed or unsupported agent field definitions', function (
    mixed $name,
    mixed $definition,
    string $message,
): void {
    expect(static fn() => AgentField::from($name, $definition))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'blank name' => ['   ', ['type' => 'string'], 'named definition'],
    'non-string name' => [0, ['type' => 'string'], 'named definition'],
    'non-array definition' => ['title', 'string', 'named definition'],
    'unsupported type' => ['title', ['type' => 'object'], 'Unsupported schema type'],
]);
