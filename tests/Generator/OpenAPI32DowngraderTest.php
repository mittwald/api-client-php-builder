<?php
namespace Mittwald\ApiToolsPHP\Generator;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use function PHPUnit\Framework\assertThat;
use function PHPUnit\Framework\equalTo;

#[CoversClass(OpenAPI32Downgrader::class)]
class OpenAPI32DowngraderTest extends TestCase
{
    public static function schemas(): array
    {
        return [
            "type list with null" => [
                ["type" => ["string", "null"]],
                ["type" => "string", "nullable" => true],
            ],
            "enum with null" => [
                ["type" => ["string", "null"], "enum" => ["a", "b", null]],
                ["type" => "string", "enum" => ["a", "b"], "nullable" => true],
            ],
            "nullable reference" => [
                ["anyOf" => [['$ref' => "#/components/schemas/X"], ["type" => "null"]], "description" => "d"],
                ["description" => "d", '$ref' => "#/components/schemas/X", "nullable" => true],
            ],
            "nullable allOf" => [
                ["anyOf" => [["allOf" => [['$ref' => "#/components/schemas/X"]]], ["type" => "null"]]],
                ["allOf" => [['$ref' => "#/components/schemas/X"]], "nullable" => true],
            ],
            "nested property" => [
                ["type" => "object", "properties" => ["a" => ["type" => ["integer", "null"]]]],
                ["type" => "object", "properties" => ["a" => ["type" => "integer", "nullable" => true]]],
            ],
            "numeric exclusive bound" => [
                ["type" => "integer", "exclusiveMinimum" => 0],
                ["type" => "integer", "exclusiveMinimum" => true, "minimum" => 0],
            ],
            "unchanged" => [
                ["type" => "string", "anyOf" => [["type" => "string"], ["type" => "integer"]]],
                ["type" => "string", "anyOf" => [["type" => "string"], ["type" => "integer"]]],
            ],
        ];
    }

    #[Test]
    #[DataProvider('schemas')]
    public function schemasAreTranslatedBackToOpenAPI30(array $schema, array $expected): void
    {
        assertThat(OpenAPI32Downgrader::downgradeSchema($schema), equalTo($expected));
    }

    #[Test]
    public function onlyOpenAPI32DocumentsAreTranslatedAndExamplesStay(): void
    {
        $operation = [
            "requestBody" => ["content" => ["application/json" => [
                "schema"  => ["type" => ["object", "null"]],
                "example" => ["type" => ["object", "null"]],
            ]]],
        ];
        $document = [
            "openapi"    => "3.2.0",
            "paths"      => ["/v2/foo" => ["query" => $operation]],
            "components" => ["schemas" => ["X" => ["type" => ["string", "null"]]]],
        ];

        $downgraded = OpenAPI32Downgrader::downgradeDocument($document);
        $media      = $downgraded["paths"]["/v2/foo"]["query"]["requestBody"]["content"]["application/json"];

        assertThat($media["schema"], equalTo(["type" => "object", "nullable" => true]));
        assertThat($media["example"], equalTo(["type" => ["object", "null"]]));
        assertThat($downgraded["components"]["schemas"]["X"], equalTo(["type" => "string", "nullable" => true]));
        assertThat(OpenAPI32Downgrader::downgradeDocument([...$document, "openapi" => "3.0.0"]), equalTo([...$document, "openapi" => "3.0.0"]));
    }
}
