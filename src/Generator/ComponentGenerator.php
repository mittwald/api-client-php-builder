<?php
namespace Mittwald\ApiToolsPHP\Generator;

use Helmich\Schema2Class\Generator\GeneratorRequest;
use Helmich\Schema2Class\Generator\Hook\ClassCreatedHook;
use Helmich\Schema2Class\Generator\Nullability;
use Helmich\Schema2Class\Generator\SchemaToClassFactory;
use Helmich\Schema2Class\Spec\SpecificationOptions;
use Helmich\Schema2Class\Spec\ValidatedSpecificationFilesItem;
use Helmich\Schema2Class\Writer\FileWriter;
use Laminas\Code\Generator\ClassGenerator;
use Laminas\Code\Generator\DocBlock\Tag\GenericTag;
use Laminas\Code\Generator\DocBlockGenerator;
use Mittwald\ApiToolsPHP\Utils\Strings\ClassNameConverter;
use Symfony\Component\Console\Output\ConsoleOutput;

class ComponentGenerator
{
    private Context $context;
    private SchemaToClassFactory $s2c;

    private static $staticComponentNameMappings = [
        "aihosting" => "AIHosting",
    ];

    public static function componentNameToClassName(string $name): string {
        $name = str_replace("de.mittwald.v1.", "", $name);

        if (isset(self::$staticComponentNameMappings[$name])) {
            return self::$staticComponentNameMappings[$name];
        }

        $parts = explode(".", $name);
        $parts = array_map(function ($p) {
            if (isset(self::$staticComponentNameMappings[$p])) {
                return self::$staticComponentNameMappings[$p];
            }
            return ClassNameConverter::toClassName($p);
        }, $parts);

        return implode("\\", $parts);
    }

    public function __construct(Context $context, SchemaToClassFactory $s2c)
    {
        $this->context = $context;
        $this->s2c = new SchemaToClassFactory();
    }

    public function generate(string $baseNamespace, array $component, string $componentName): void
    {
        // Classes describe the non-null values only; whether null is allowed is
        // up to the properties using them. This also turns `type: [X, "null"]`
        // into `type: X` and `anyOf: [X, {type: "null"}]` into X.
        $component = Nullability::withoutNull($component);

        // Special treatment for inlined item types
        if (isset($component["items"])) {
            $this->generate($baseNamespace, $component["items"], $componentName . "Item");
            return;
        }

        if (isset($component["oneOf"])) {
            foreach ($component["oneOf"] as $id => $oneOf) {
                if (!isset($oneOf['$ref'])) {
                    $this->generate($baseNamespace, $oneOf, $componentName . "Alternative" . ($id + 1));
                }
            }
            return;
        }

        if (!isset($component["properties"]) && !isset($component["enum"]) && !isset($component["allOf"])) {
            trigger_error("Component {$componentName} is not an object, skipping.", E_USER_WARNING);
            return;
        }

        // Add a fallback case for values added to the API after generation; see TolerantReferencedTypeEnum.
        if (isset($component["enum"]) && ($component["type"] ?? null) === "string") {
            $component["enum"][] = TolerantReferencedTypeEnum::FallbackValue;
        }

        $className = $baseNamespace . "\\" . static::componentNameToClassName($componentName);
        $namespace = substr($className, 0, strrpos($className, "\\"));
        $classNameWithoutNamespace = substr($className, strrpos($className, "\\") + 1);
        $outputDir = GeneratorUtil::outputDirForClass($this->context, $className);

        $spec = new ValidatedSpecificationFilesItem($namespace, $classNameWithoutNamespace, $outputDir);
        $opts = (new SpecificationOptions())
            ->withTargetPHPVersion("8.2")
            ->withTreatValuesWithDefaultAsOptional(true)
            ->withInlineAllofReferences(true)
            ->withNewValidatorClassExpr("new \Mittwald\ApiClient\Validator\Validator()");

        $request = new GeneratorRequest($component, $spec, $opts);
        $request = $request->withReferenceLookup(new SchemaReferenceLookup($this->context, tolerantEnums: true));
        $request = $request->withHook(new class($component, $componentName) implements ClassCreatedHook {
            function __construct(private readonly array $component, private readonly string $componentName) {}

            function onClassCreated(string $className, ClassGenerator $class): void
            {
                $docBlock = $class->getDocBlock() ?? new DocBlockGenerator();
                $docBlock->setShortDescription($this->component["description"] ?? "Auto-generated class for {$this->componentName}.");
                $docBlock->setLongDescription(CommentUtils::AutoGenerationNotice);
                $docBlock->setTag(new GenericTag("generated"));
                $docBlock->setTag(new GenericTag("see", CommentUtils::AutoGeneratorURL));

                $class->setDocBlock($docBlock);
            }
        });

        $output = new ConsoleOutput();
        $writer = new FileWriter($output);

        try {
            $this->s2c->build($writer, $output)->schemaToClass($request);
        } catch (\Exception $e) {
            var_dump($component);
            throw $e;
        }
    }


}