<?php

namespace Mittwald\ApiToolsPHP\Generator;

use Helmich\Schema2Class\Generator\GeneratorRequest;
use Helmich\Schema2Class\Generator\ReferencedType;

/**
 * Reference to a map component ({type: object, additionalProperties: {$ref: ...}}).
 * Such components get no class of their own; they are represented as
 * string-keyed arrays of the value type.
 */
class ReferencedTypeMap implements ReferencedType
{
    public function __construct(private readonly ReferencedType $valueType)
    {
    }

    function name(): string
    {
        return "array<string, {$this->valueType->name()}>";
    }

    function typeAnnotation(GeneratorRequest $req): string
    {
        return "array<string, {$this->valueType->typeAnnotation($req)}>";
    }

    function typeHint(GeneratorRequest $req): ?string
    {
        return "array";
    }

    function serializedInputTypeHint(GeneratorRequest $req): ?string
    {
        return "array";
    }

    function serializedTypeHint(GeneratorRequest $req): ?string
    {
        return "array";
    }

    function typeAssertionExpr(GeneratorRequest $req, string $expr): string
    {
        $map = "array_map(fn(\$v): bool => {$this->valueType->typeAssertionExpr($req, '$v')}, $expr)";
        return "is_array($expr) && array_reduce($map, fn(bool \$c, bool \$i): bool => \$c && \$i, true)";
    }

    function inputAssertionExpr(GeneratorRequest $req, string $expr): string
    {
        $map = "array_map(fn(\$v): bool => {$this->valueType->inputAssertionExpr($req, '$v')}, $expr)";
        return "is_array($expr) && array_reduce($map, fn(bool \$c, bool \$i): bool => \$c && \$i, true)";
    }

    function inputMappingExpr(GeneratorRequest $req, string $expr, ?string $validateExpr): string
    {
        $valueType = $this->valueType->typeHint($req);
        if ($valueType) {
            $valueType = " : {$valueType}";
        }

        $inputType = $this->valueType->serializedInputTypeHint($req);
        if ($inputType) {
            $inputType = "{$inputType} ";
        }

        return "array_map(fn({$inputType}\$v){$valueType} => {$this->valueType->inputMappingExpr($req, '$v', $validateExpr)}, (array)$expr)";
    }

    function outputMappingExpr(GeneratorRequest $req, string $expr): string
    {
        return "array_map(fn(\$v): {$this->valueType->serializedTypeHint($req)} => {$this->valueType->outputMappingExpr($req, '$v')}, $expr)";
    }
}
