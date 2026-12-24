<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema\Tests;

use EugeneErg\SyncSchema\Arguments;
use EugeneErg\SyncSchema\Check;
use EugeneErg\SyncSchema\Command;
use EugeneErg\SyncSchema\Document;
use EugeneErg\SyncSchema\Gives;
use EugeneErg\SyncSchema\JsonSchema;
use EugeneErg\SyncSchema\ManyField;
use EugeneErg\SyncSchema\OneField;
use EugeneErg\SyncSchema\Read;
use EugeneErg\SyncSchema\Key;
use EugeneErg\SyncSchema\KeyOf;
use EugeneErg\SyncSchema\KeyType;
use EugeneErg\SyncSchema\Problem;
use EugeneErg\SyncSchema\Type;
use EugeneErg\SyncSchema\ValueField;
use EugeneErg\SyncSchema\Writer;
use JsonException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\SyncSchema')]
final class BuildTest extends TestCase
{
    /** @throws JsonException */
    public function testADocumentIsPutTogetherByHand(): void
    {
        $title = JsonSchema::of(['type' => 'string', 'maxLength' => 200]);
        $document = new Document(
            types: ['book' => new Type(new Key('id', KeyType::Integer), ['title' => new ValueField($title), 'any' => new ValueField(JsonSchema::of(true))])],
            commands: [
                'renameBook' => new Command(
                    new Arguments(JsonSchema::of(['type' => 'object', 'properties' => ['id' => ['type' => 'string'], 'title' => $title->data], 'required' => ['id', 'title']]), ['id' => new KeyOf('book')]),
                    rejections: ['title_taken' => 'There is such a title already.'],
                ),
                'clear' => new Command(),
            ],
        );

        self::assertSame([], Check::problems($document));
        self::assertSame(<<<'JSON'
            {
                "protocol": 1,
                "types": {
                    "book": {
                        "key": {
                            "name": "id",
                            "type": "integer"
                        },
                        "fields": {
                            "any": {
                                "schema": true
                            },
                            "title": {
                                "schema": {
                                    "type": "string",
                                    "maxLength": 200
                                }
                            }
                        }
                    }
                },
                "reads": {},
                "commands": {
                    "clear": {},
                    "renameBook": {
                        "args": {
                            "type": "object",
                            "properties": {
                                "id": {
                                    "type": "string"
                                },
                                "title": {
                                    "type": "string",
                                    "maxLength": 200
                                }
                            },
                            "required": [
                                "id",
                                "title"
                            ]
                        },
                        "keys": {
                            "id": {
                                "keyOf": "book"
                            }
                        },
                        "rejects": {
                            "title_taken": "There is such a title already."
                        }
                    }
                },
                "limits": {
                    "page": 200,
                    "commands": 100,
                    "retentionDays": 30
                }
            }

            JSON, Writer::write($document));
    }

    /** @throws JsonException */
    public function testNothingIsTakenForGranted(): void
    {
        $document = new Document(
            types: ['book' => new Type(new Key('id', KeyType::Integer), ['next' => new OneField('book'), 'parts' => new ManyField('book'), 'title' => new ValueField(JsonSchema::of(true))])],
            reads: ['books' => new Read('book', Gives::List)],
        );

        self::assertStringContainsString(
            '"fields":{"next":{"one":"book"},"parts":{"many":"book"},"title":{"schema":true}}}},"reads":{"books":{"returns":"book","list":true}},"commands":{}',
            json_encode(json_decode(Writer::write($document), flags: JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR),
        );
    }

    public function testWhatIsPutTogetherWrongIsToldByTheCheck(): void
    {
        $document = new Document(types: ['book' => new Type(new Key('the id', KeyType::String), [])]);

        self::assertEquals(
            [new Problem('/types/book/key/name', '"the id" must be named with letters, digits and _, and not begin with a digit.')],
            Check::problems($document),
        );
    }

    /** @throws JsonException */
    public function testAFieldOfNoKindIsNotWritten(): void
    {
        $field = new StrangeField(false, null, false);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/StrangeField is no field of the standard\.$/s');
        Writer::write(new Document(types: ['book' => new Type(new Key('id', KeyType::Integer), ['x' => $field])]));
    }

    /** @throws JsonException */
    public function testASchemaIsMadeOfArrays(): void
    {
        $schema = JsonSchema::of([
            'properties' => [],
            '$defs' => ['0' => ['type' => 'null'], '1' => true],
            'allOf' => [['properties' => []]],
            'anyOf' => [['properties' => ['a' => ['items' => ['type' => 'string']]]], false],
            'default' => 1.0,
            'required' => [],
        ]);

        self::assertSame(
            '{"properties":{},"$defs":{"0":{"type":"null"},"1":true},"allOf":[{"properties":{}}],"anyOf":[{"properties":{"a":{"items":{"type":"string"}}}},false],"default":1.0,"required":[]}',
            json_encode($schema->data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
        );
        self::assertFalse(JsonSchema::of(false)->data);
    }
}
