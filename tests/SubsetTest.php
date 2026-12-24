<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema\Tests;

use EugeneErg\SyncSchema\JsonSchema;
use EugeneErg\SyncSchema\Subset;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\SyncSchema')]
final class SubsetTest extends TestCase
{
    /** @throws JsonException */
    #[TestWith(['{"type":"string"}', '{"type":"string"}'])]
    #[TestWith(['{"type":"string"}', 'true'])]
    #[TestWith(['{"type":"string"}', '{"title":"x"}'])]
    #[TestWith(['true', '{}'])]
    #[TestWith(['false', '{"type":"string"}'])]
    #[TestWith(['false', 'false'])]
    #[TestWith(['{"type":"string","description":"a","default":"b"}', '{"type":"string","description":"c"}'])]
    #[TestWith(['{"type":"string"}', '{"type":["string","null"]}'])]
    #[TestWith(['{"type":"integer"}', '{"type":"number"}'])]
    #[TestWith(['{"enum":["a",null]}', '{"type":["string","null"]}'])]
    #[TestWith(['{"enum":[true,1,1.5,"a",{},[],null]}', '{"type":["boolean","integer","number","string","object","array","null"]}'])]
    #[TestWith(['{"const":1}', '{"type":"number"}'])]
    #[TestWith(['{"enum":["a"]}', '{"enum":["a","b"]}'])]
    #[TestWith(['{"const":"a"}', '{"enum":["a","b"]}'])]
    #[TestWith(['{"enum":["a"]}', '{"const":"a"}'])]
    #[TestWith(['{"const":null}', '{"const":null}'])]
    #[TestWith(['{"type":"string","minLength":2,"maxLength":3}', '{"type":"string","minLength":2,"maxLength":3}'])]
    #[TestWith(['{"type":"string","minLength":2,"maxLength":3}', '{"type":"string","minLength":1,"maxLength":4}'])]
    #[TestWith(['{"type":"array","minItems":2,"maxItems":3}', '{"type":"array","minItems":1,"maxItems":4}'])]
    #[TestWith(['{"type":"object","minProperties":2,"maxProperties":3}', '{"type":"object","minProperties":1,"maxProperties":4}'])]
    #[TestWith(['{"type":"integer","minimum":2,"maximum":3}', '{"type":"integer","minimum":2,"maximum":3}'])]
    #[TestWith(['{"type":"number","minimum":2.5,"maximum":3}', '{"type":"number","exclusiveMinimum":2,"exclusiveMaximum":3.5}'])]
    #[TestWith(['{"exclusiveMinimum":2,"exclusiveMaximum":3}', '{"exclusiveMinimum":2,"exclusiveMaximum":3}'])]
    #[TestWith(['{"exclusiveMinimum":2,"exclusiveMaximum":3}', '{"minimum":2,"maximum":3}'])]
    #[TestWith(['{"type":"string","pattern":"^a"}', '{"pattern":"^a"}'])]
    #[TestWith(['{"type":"null"}', '{"type":["string","integer","array","object","null"],"minLength":1,"maxLength":2,"pattern":"a","format":"b","minimum":1,"exclusiveMinimum":1,"maximum":2,"exclusiveMaximum":2,"multipleOf":2,"minItems":1,"maxItems":2,"items":false,"uniqueItems":true,"minProperties":1,"maxProperties":2,"properties":{"a":false},"additionalProperties":false,"required":["a"]}'])]
    #[TestWith(['{"type":"array","items":{"type":"integer"}}', '{"type":"array","items":{"type":"number"}}'])]
    #[TestWith(['{"properties":{"a":{"type":"string"}},"required":["a","b"]}', '{"properties":{"a":{"type":["string","null"]}},"required":["a"]}'])]
    #[TestWith(['{"additionalProperties":{"type":"integer"}}', '{"properties":{"a":{"type":"number"}},"additionalProperties":{"type":"number"}}'])]
    #[TestWith(['{"properties":{"a":{"type":"string"}},"additionalProperties":false}', '{"properties":{"a":true},"additionalProperties":false}'])]
    #[TestWith(['{"$ref":"#/$defs/Tree"}', '{"$ref":"#/$defs/Tree"}'])]
    #[TestWith(['{"$ref":"#/$defs/Text","maxLength":5}', '{"type":"string","maxLength":5}'])]
    #[TestWith(['{"$ref":"#/$defs/Alias"}', '{"$ref":"#/$defs/Text"}'])]
    #[TestWith(['{"$ref":"#/$defs/Nothing"}', '{"type":"string"}'])]
    #[TestWith(['{"type":"string"}', '{"$ref":"#/$defs/Loop"}'])]
    #[TestWith(['{"anyOf":[{"type":"string"},{"type":"null"}]}', '{"type":["string","null"]}'])]
    #[TestWith(['{"anyOf":[false,{"type":"null"}]}', '{"type":"null"}'])]
    #[TestWith(['{"anyOf":[{"$ref":"#/$defs/Text"},{"type":"string","minLength":2}],"maxLength":5}', '{"type":"string","maxLength":5}'])]
    #[TestWith(['{"type":["string","null"]}', '{"anyOf":[{"type":"string"},{"type":"null"}]}'])]
    #[TestWith(['{"const":"a"}', '{"anyOf":[{"type":"null"},{"$ref":"#/$defs/Text"}]}'])]
    #[TestWith(['{"anyOf":[{"$ref":"#/$defs/Tree"},{"type":"null"}]}', '{"anyOf":[{"type":"null"},{"$ref":"#/$defs/Tree"}]}'])]
    #[TestWith(['{"oneOf":[{"$ref":"#/$defs/Text"},{"title":"a","minimum":1,"type":"integer"}]}', '{"oneOf":[{"type":"string"},{"type":"integer","minimum":1,"title":"b"}]}'])]
    #[TestWith(['{"allOf":[{"$ref":"#/$defs/Tree"}]}', '{"allOf":[{"$ref":"#/$defs/Tree"}]}'])]
    public function testFits(string $narrow, string $wide): void
    {
        self::assertSame([], self::differences($narrow, $wide));
    }

    /** @throws JsonException */
    #[DataProvider('provideDoesNotFitCases')]
    public function testDoesNotFit(string $narrow, string $wide, string ...$expected): void
    {
        self::assertSame(array_values($expected), self::differences($narrow, $wide));
    }

    /** @return iterable<string, non-empty-list<string>> */
    public static function provideDoesNotFitCases(): iterable
    {
        yield 'anything' => ['true', '{"type":["string","null"]}', ' type: any is not among string, null'];

        yield 'nothing is allowed' => ['{}', 'false', ' nothing is allowed there now'];

        yield 'types' => ['{"type":["string","number","null"]}', '{"type":["integer","string"]}', ' type: number, null is not among integer, string'];

        yield 'types of values' => ['{"enum":["a","b",1,1.5,null,true,[],{}]}', '{"type":"x"}', ' type: string, integer, number, null, boolean, array, object is not among x'];

        yield 'values' => ['{"enum":["a","b","c"]}', '{"enum":["a","d"]}', ' enum: "b", "c" is not among "a", "d"'];

        yield 'any value' => ['{"type":"string"}', '{"const":"a"}', ' enum: any is not among "a"'];

        yield 'lengths' => ['{"minLength":1,"maxLength":3}', '{"minLength":2,"maxLength":2}', ' minLength: 1 is not within 2', ' maxLength: 3 is not within 2'];

        yield 'no lengths' => ['{"type":"string"}', '{"minLength":2,"maxLength":2}', ' minLength: nothing is not within 2', ' maxLength: nothing is not within 2'];

        yield 'counts' => ['{"minItems":1,"maxItems":3}', '{"minItems":2,"maxItems":2}', ' minItems: 1 is not within 2', ' maxItems: 3 is not within 2'];

        yield 'counts of fields' => ['{"minProperties":1,"maxProperties":3}', '{"minProperties":2,"maxProperties":2}', ' minProperties: 1 is not within 2', ' maxProperties: 3 is not within 2'];

        yield 'bounds' => ['{"minimum":1,"maximum":3}', '{"minimum":2,"maximum":2.5}', ' minimum: 1 is not within 2', ' maximum: 3 is not within 2.5'];

        yield 'bounds of an integer' => ['{"type":["null","integer"]}', '{"type":["integer","null"],"minimum":2,"multipleOf":2}', ' minimum: nothing is not within 2', ' multipleOf: nothing is not within 2'];

        yield 'bounds with the edge' => ['{"minimum":1,"maximum":3}', '{"exclusiveMinimum":1,"exclusiveMaximum":3}', ' exclusiveMinimum: nothing is not within 1', ' exclusiveMaximum: nothing is not within 3'];

        yield 'bounds without the edge' => ['{"exclusiveMinimum":1,"exclusiveMaximum":3}', '{"minimum":2,"maximum":2}', ' minimum: nothing is not within 2', ' maximum: nothing is not within 2'];

        yield 'another rule' => ['{"pattern":"^a/"}', '{"pattern":"^b/ё"}', ' pattern: "^a/" is not within "^b/ё"'];

        yield 'items' => ['{"type":"array"}', '{"items":{"type":"string"}}', '/items type: any is not among string'];

        yield 'fields' => [
            '{"properties":{"a":{"type":"null"}},"additionalProperties":{"type":"integer"}}',
            '{"properties":{"a":{"type":"string"},"b/c":{"type":"string"}}}',
            '/properties/a type: null is not among string',
            '/properties/b~1c type: integer is not among string',
        ];

        yield 'a field that is not named' => ['{"type":"object"}', '{"properties":{"a":{"type":"string"}}}', '/properties/a type: any is not among string'];

        yield 'other fields' => [
            '{"properties":{"a":{"type":"null"},"b":{"type":"null"},"c":{"type":"null"}}}',
            '{"properties":{"a":true},"additionalProperties":{"type":"string"}}',
            '/additionalProperties type: any is not among string',
            '/properties/b type: null is not among string',
            '/properties/c type: null is not among string',
        ];

        yield 'fields that must be' => ['{"required":["a"]}', '{"required":["b","a","c"]}', '/properties/b it may be left out, and must not be', '/properties/c it may be left out, and must not be'];

        yield 'none of them must be' => ['{}', '{"required":["b"]}', '/properties/b it may be left out, and must not be'];

        yield 'inside a tree' => ['{"$ref":"#/$defs/Tree"}', '{"$ref":"#/$defs/Hedge"}', '/properties/name type: string is not among integer'];

        yield 'inside what is no tree' => [
            '{"type":"object","properties":{"name":{"type":"string"},"inside":{"type":"array","items":{"type":"string"}}}}',
            '{"$ref":"#/$defs/Tree"}',
            '/properties/inside/items type: string is not among object',
        ];

        yield 'references in a circle' => ['{"$ref":"#/$defs/Ping"}', '{"type":"string"}', ' type: any is not among string'];

        yield 'zero' => ['{"type":"integer"}', '{"minimum":0}', ' minimum: nothing is not within 0'];

        yield 'two rules of other fields' => [
            '{"properties":{"b":{"type":["null","string"]}},"additionalProperties":false}',
            '{"additionalProperties":{"type":"string","maxLength":5}}',
            '/properties/b type: null is not among string',
            '/properties/b maxLength: nothing is not within 5',
        ];

        yield 'a list and an object' => ['{"x":[true]}', '{"x":{"0":true}}', ' x: [true] is not within {"0":true}'];

        yield 'a reference to what allows nothing' => ['{"type":"string"}', '{"$ref":"#/$defs/Nothing"}', ' nothing is allowed there now'];

        yield 'a reference to itself' => ['{"$ref":"#/$defs/Loop"}', '{"type":"string"}', ' type: any is not among string'];

        yield 'an unknown reference' => ['{"$ref":"#/$defs/Unknown"}', '{"type":"string"}', ' type: any is not among string'];

        yield 'both a reference and a rule by its side' => ['{"type":"string","maxLength":5}', '{"$ref":"#/$defs/Short","maxLength":5}', ' maxLength too: nothing is not within 3'];

        yield 'one of them' => ['{"anyOf":[{"type":"string"},{"type":"null"},{"type":"integer"}]}', '{"type":"string"}', ' type: null is not among string', ' type: integer is not among string'];

        yield 'none of them' => ['{"type":["string","integer","null"]}', '{"anyOf":[{"type":"string"},{"type":"boolean"}]}', ' anyOf: integer fits none of them', ' anyOf: null fits none of them'];

        yield 'none of them at all' => ['true', '{"anyOf":[{"type":"string"}]}', ' anyOf: it fits none of them'];

        yield 'another set' => ['{"oneOf":[{"type":"string"},true]}', '{"oneOf":[{"type":"null"},true]}', ' oneOf: [{"type":"string"},true] is not within [{"type":"null"},true]'];

        yield 'an order that matters' => ['{"prefixItems":[true,false]}', '{"prefixItems":[false,true]}', ' prefixItems: [true,false] is not within [false,true]'];
    }

    /**
     * @return list<string>
     *
     * @throws JsonException
     */
    private static function differences(string $narrow, string $wide): array
    {
        $tree = static fn(string $type): JsonSchema => JsonSchema::of(['type' => 'object', 'properties' => [
            'name' => ['type' => $type],
            'inside' => ['type' => 'array', 'items' => ['$ref' => $type === 'string' ? '#/$defs/Tree' : '#/$defs/Hedge']],
        ]]);
        $definitions = [
            'Tree' => $tree('string'),
            'Hedge' => $tree('integer'),
            'Text' => JsonSchema::of(['type' => 'string', 'title' => 'x']),
            'Short' => JsonSchema::of(['type' => 'string', 'maxLength' => 3]),
            'Alias' => JsonSchema::of(['$ref' => '#/$defs/Text']),
            'Loop' => JsonSchema::of(['$ref' => '#/$defs/Loop']),
            'Ping' => JsonSchema::of(['$ref' => '#/$defs/Pong']),
            'Pong' => JsonSchema::of(['$ref' => '#/$defs/Ping']),
            'Nothing' => JsonSchema::of(false),
        ];
        $differences = (new Subset($definitions, $definitions))->differences(json_decode($narrow, flags: JSON_THROW_ON_ERROR), json_decode($wide, flags: JSON_THROW_ON_ERROR));

        return array_map(static fn(array $difference): string => implode(' ', $difference), $differences);
    }
}
