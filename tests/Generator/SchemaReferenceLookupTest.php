<?php
namespace Mittwald\ApiToolsPHP\Generator;

use Helmich\Schema2Class\Generator\ReferencedTypeClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use function PHPUnit\Framework\assertThat;
use function PHPUnit\Framework\equalTo;
use function PHPUnit\Framework\isInstanceOf;

#[CoversClass(SchemaReferenceLookup::class)]
class SchemaReferenceLookupTest extends TestCase
{
    private SchemaReferenceLookup $lookup;

    protected function setUp(): void
    {
        $context = new Context("/tmp", [
            "info" => ["version" => "2"],
            "components" => [
                "schemas" => [
                    "de.mittwald.v1.foo.Bar" => [
                        "type" => "object",
                        "properties" => ["id" => ["type" => "string"]],
                    ],
                    "de.mittwald.v1.foo.BarMap" => [
                        "type" => "object",
                        "additionalProperties" => ['$ref' => "#/components/schemas/de.mittwald.v1.foo.Bar"],
                    ],
                    "de.mittwald.v1.foo.BarWithExtras" => [
                        "type" => "object",
                        "properties" => ["id" => ["type" => "string"]],
                        "additionalProperties" => ['$ref' => "#/components/schemas/de.mittwald.v1.foo.Bar"],
                    ],
                ],
            ],
        ]);

        $this->lookup = new SchemaReferenceLookup($context);
    }

    #[Test]
    public function referenceToMapComponentIsResolvedToMapOfValueType(): void
    {
        $type = $this->lookup->lookupReference("#/components/schemas/de.mittwald.v1.foo.BarMap");

        assertThat($type, isInstanceOf(ReferencedTypeMap::class));
        assertThat($type->name(), equalTo("array<string, Mittwald\\ApiClient\\Generated\\V2\\Schemas\\Foo\\Bar>"));
    }

    #[Test]
    public function referenceToObjectWithPropertiesAndAdditionalPropertiesIsResolvedToClass(): void
    {
        $type = $this->lookup->lookupReference("#/components/schemas/de.mittwald.v1.foo.BarWithExtras");

        assertThat($type, isInstanceOf(ReferencedTypeClass::class));
        assertThat($type->name(), equalTo("Mittwald\\ApiClient\\Generated\\V2\\Schemas\\Foo\\BarWithExtras"));
    }
}
