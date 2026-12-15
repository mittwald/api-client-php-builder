<?php

namespace Mittwald\ApiToolsPHP\Generator;

/**
 * Translates the schemas of an OpenAPI 3.2 document back into the OpenAPI 3.0 form.
 *
 * The gateway serves the spec as OpenAPI 3.2 on `?openapiVersion=3.2`, mainly so that QUERY routes (RFC 10008)
 * appear as the `query` operation. Its translation only rewrites how nullability and exclusive bounds are written
 * (JSON Schema 2020-12). helmich/schema2class understands the OpenAPI 3.0 form only: it builds no class for an
 * object schema whose `type` is a list, for example. So the schemas are translated back here, which is the exact
 * inverse of the gateway's translation, and the generated client is the same for both spec versions:
 *
 * - `type: [X, "null"]` → `type: X` with `nullable: true`
 * - `null` among the `enum` values → removed, with `nullable: true`
 * - `anyOf: [<$ref, allOf, oneOf or anyOf>, {type: "null"}]` → the composition with `nullable: true`
 * - numeric `exclusiveMinimum`/`exclusiveMaximum` → `minimum`/`maximum` with the boolean form
 *
 * Operations (including `query`) are left as they are; example values are data and stay untouched.
 */
class OpenAPI32Downgrader
{
    private const array SCHEMA_MAP_KEYS    = ["properties", "patternProperties"];
    private const array SCHEMA_LIST_KEYS   = ["allOf", "oneOf", "anyOf", "prefixItems"];
    private const array SINGLE_SCHEMA_KEYS = ["items", "not", "additionalProperties"];

    public static function isOpenAPI32(array $document): bool
    {
        return str_starts_with((string)($document["openapi"] ?? ""), "3.2.");
    }

    public static function downgradeDocument(array $document): array
    {
        if (!self::isOpenAPI32($document)) {
            return $document;
        }

        $componentSchemas = $document["components"]["schemas"] ?? null;
        $document         = self::downgradeSchemasIn($document);

        if (is_array($componentSchemas)) {
            $document["components"]["schemas"] = array_map(self::downgradeSchema(...), $componentSchemas);
        }

        return $document;
    }

    /**
     * Walks the non-schema parts of the document and translates every schema found under a `schema` key.
     * `components.schemas` is handled by the caller.
     */
    private static function downgradeSchemasIn(array $node): array
    {
        foreach ($node as $key => $value) {
            if (!is_array($value) || $key === "example" || $key === "examples") {
                continue;
            }

            $node[$key] = $key === "schema" ? self::downgradeSchema($value) : self::downgradeSchemasIn($value);
        }
        return $node;
    }

    public static function downgradeSchema(mixed $input): mixed
    {
        if (!is_array($input) || array_is_list($input)) {
            return $input;
        }

        $schema = $input;

        foreach (self::SCHEMA_MAP_KEYS as $key) {
            if (isset($schema[$key]) && is_array($schema[$key])) {
                $schema[$key] = array_map(self::downgradeSchema(...), $schema[$key]);
            }
        }
        foreach (self::SCHEMA_LIST_KEYS as $key) {
            if (isset($schema[$key]) && is_array($schema[$key]) && array_is_list($schema[$key])) {
                $schema[$key] = array_map(self::downgradeSchema(...), $schema[$key]);
            }
        }
        foreach (self::SINGLE_SCHEMA_KEYS as $key) {
            if (isset($schema[$key]) && is_array($schema[$key]) && !array_is_list($schema[$key])) {
                $schema[$key] = self::downgradeSchema($schema[$key]);
            }
        }

        $schema = self::downgradeExclusiveBound($schema, "exclusiveMinimum", "minimum");
        $schema = self::downgradeExclusiveBound($schema, "exclusiveMaximum", "maximum");

        $nullable = false;

        if (isset($schema["type"]) && is_array($schema["type"]) && in_array("null", $schema["type"], true)) {
            $types = array_values(array_filter($schema["type"], fn($type) => $type !== "null"));
            if (count($types) > 0) {
                $schema["type"] = count($types) === 1 ? $types[0] : $types;
                $nullable       = true;
            }
        }

        if (isset($schema["enum"]) && is_array($schema["enum"]) && in_array(null, $schema["enum"], true)) {
            $schema["enum"] = array_values(array_filter($schema["enum"], fn($value) => $value !== null));
            $nullable       = true;
        }

        $composition = self::nullableComposition($schema);
        if ($composition !== null) {
            unset($schema["anyOf"]);
            $schema   = [...$schema, ...$composition];
            $nullable = true;
        }

        if ($nullable) {
            $schema["nullable"] = true;
        }

        return $schema;
    }

    /**
     * Returns the composition of `anyOf: [<composition>, {type: "null"}]`, or null if the schema is not of this form.
     */
    private static function nullableComposition(array $schema): ?array
    {
        $anyOf = $schema["anyOf"] ?? null;
        if (!is_array($anyOf) || count($anyOf) !== 2 || !array_is_list($anyOf)) {
            return null;
        }

        [$first, $second] = $anyOf;
        if (self::isNullSchema($second) && !self::isNullSchema($first) && is_array($first)) {
            return $first;
        }
        if (self::isNullSchema($first) && !self::isNullSchema($second) && is_array($second)) {
            return $second;
        }

        return null;
    }

    private static function isNullSchema(mixed $schema): bool
    {
        return is_array($schema) && $schema === ["type" => "null"];
    }

    private static function downgradeExclusiveBound(array $schema, string $exclusiveKey, string $boundKey): array
    {
        if (!isset($schema[$exclusiveKey]) || !is_int($schema[$exclusiveKey]) && !is_float($schema[$exclusiveKey])) {
            return $schema;
        }

        $schema[$boundKey]     = $schema[$exclusiveKey];
        $schema[$exclusiveKey] = true;
        return $schema;
    }
}
