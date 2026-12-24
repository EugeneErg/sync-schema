<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema\Tests;

use EugeneErg\SyncSchema\Gives;
use EugeneErg\SyncSchema\InvalidDocument;
use EugeneErg\SyncSchema\KeyOf;
use EugeneErg\SyncSchema\KeyType;
use EugeneErg\SyncSchema\Limits;
use EugeneErg\SyncSchema\ManyField;
use EugeneErg\SyncSchema\NewKey;
use EugeneErg\SyncSchema\OneField;
use EugeneErg\SyncSchema\Problem;
use EugeneErg\SyncSchema\Reader;
use EugeneErg\SyncSchema\ValueField;
use EugeneErg\SyncSchema\Writer;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\SyncSchema')]
final class ReaderTest extends TestCase
{
    private const string TEXT = '"type":"string"';

    public function testReadsTheExampleOfTheStandard(): void
    {
        $document = Reader::read(Bookshop::json());
        $book = self::of($document->types, 'book');

        self::assertSame(1, $document->protocol);
        self::assertSame(['id', KeyType::Integer], [$book->key->name, $book->key->type]);
        self::assertSame('revision', $book->version?->name);
        self::assertTrue($book->hasLookup);
        self::assertFalse($book->isDeprecated);
        self::assertNull(self::of($document->types, 'author')->version);
        $author = self::of($book->fields, 'author');
        self::assertInstanceOf(OneField::class, $author);
        self::assertSame('author', $author->type);
        $cost = self::of($book->fields, 'cost');
        self::assertInstanceOf(ValueField::class, $cost);
        self::assertTrue($cost->isHidden);
        $editions = self::of($book->fields, 'editions');
        self::assertInstanceOf(ManyField::class, $editions);
        self::assertFalse($editions->isPaged);
        self::assertNull($editions->arguments->schema);
        $reviews = self::of($book->fields, 'reviews');
        self::assertInstanceOf(ManyField::class, $reviews);
        self::assertTrue($reviews->isPaged);
        self::assertNotNull($reviews->arguments->schema);
        self::assertSame([Gives::One, 'id'], [self::of($document->reads, 'book')->gives, self::of($document->reads, 'book')->key]);
        self::assertSame([Gives::Page, null], [self::of($document->reads, 'books')->gives, self::of($document->reads, 'books')->key]);
        $create = self::of($document->commands, 'createReview');
        self::assertEquals(['book' => new KeyOf('book', true), 'id' => new NewKey('review')], $create->arguments->keys);
        self::assertSame(['photo'], $create->arguments->files);
        self::assertNull($create->result);
        self::assertSame([false, false], [$create->isReplaceable, $create->anyVersion]);
        self::assertTrue(self::of($document->commands, 'renameBook')->isReplaceable);
        self::assertSame('The book is gone.', self::of($document->commands, 'renameBook')->rejections['no_book'] ?? null);
        self::assertNotNull(self::of($document->commands, 'countBooks')->result);
        self::assertEquals(new Limits(200, 100, 30), $document->limits);
        self::assertArrayHasKey('Money', $document->definitions);
    }

    public function testReadsTheSmallestDocument(): void
    {
        $document = Reader::read('{"protocol": 2}');

        self::assertSame(2, $document->protocol);
        self::assertEquals(new Limits(1, 1, 1), Reader::read('{"protocol":1,"limits":{"page":1,"commands":1,"retentionDays":1}}')->limits);
        self::assertSame([[], [], [], []], [$document->types, $document->reads, $document->commands, $document->definitions]);
        self::assertEquals(new Limits(), $document->limits);
    }

    /** @throws JsonException */
    public function testPassesOverWhatItDoesNotKnow(): void
    {
        $json = Bookshop::with(['/x-made-by' => 'hand', '/types/book/fields/title/future' => [1], '/commands/renameBook/x' => true]);

        self::assertEquals(Reader::read(Bookshop::json()), Reader::read($json));
    }

    /** @throws JsonException */
    public function testWhatIsReadIsWrittenTheSame(): void
    {
        $json = Bookshop::with([
            '/limits' => ['page' => 5, 'commands' => 6, 'retentionDays' => 7],
            '/types/book/description' => 'A book: «ё»/',
            '/types/book/deprecated' => true,
            '/types/review/lookup' => false,
            '/types/book/fields/title/description' => 'Its title',
            '/types/book/fields/title/deprecated' => true,
            '/types/book/fields/author/description' => 'Who wrote it',
            '/types/book/fields/author/deprecated' => true,
            '/types/book/fields/author/hidden' => true,
            '/types/book/fields/reviews/description' => 'Of readers',
            '/types/book/fields/reviews/deprecated' => true,
            '/types/book/fields/reviews/hidden' => true,
            '/reads/book/description' => 'One',
            '/reads/book/deprecated' => true,
            '/reads/all' => ['returns' => 'book', 'list' => true],
            '/commands/createReview/keys/id/fromClient' => true,
            '/commands/renameBook/description' => 'Renames',
            '/commands/renameBook/deprecated' => true,
            '/commands/renameBook/anyVersion' => true,
            '/$defs/Any' => true,
        ]);
        $written = Writer::write(Reader::read($json));

        self::assertJsonStringEqualsJsonString($json, $written);
        self::assertSame($written, Writer::write(Reader::read($written)));
        self::assertStringContainsString('"A book: «ё»/"', $written);
    }

    /** @param list<string> $expected */
    #[DataProvider('provideRefusesWhatIsNoDocumentCases')]
    public function testRefusesWhatIsNoDocument(string $json, array $expected): void
    {
        self::assertSame($expected, self::problems($json));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function provideRefusesWhatIsNoDocumentCases(): iterable
    {
        yield 'no JSON' => ['{', ['It is not JSON: Syntax error.']];

        yield 'a list' => ['[]', ['It must be an object.']];

        yield 'no protocol' => ['{}', ['/protocol: There must be the version of the protocol.']];
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @throws JsonException
     */
    #[DataProvider('provideTellsWhatIsWrongCases')]
    public function testTellsWhatIsWrong(array $changes, string ...$expected): void
    {
        self::assertSame(array_values($expected), self::problems(Bookshop::with($changes)));
    }

    /** @return iterable<string, non-empty-list<array<string, mixed>|string>> */
    public static function provideTellsWhatIsWrongCases(): iterable
    {
        $text = ['type' => 'string'];
        $args = static fn(mixed $schema): array => ['/reads/book/args/properties/id' => $schema];
        $noNames = '/reads/book/keys/id: The argument "id" must be a string, or a list of them, with no other rule: a temporary name may be in its place.';
        $noNew = '/commands/createReview/keys/id: The argument "id" must be a string with no other rule: a temporary name is in its place.';

        yield 'all at once, and nothing of the whole' => [
            ['/protocol' => 'one', '/types/book/key/type' => 'uuid', '/reads/book/returns' => 'nothing', '/limits/page' => true, '/commands/renameBook/rejects/no_book' => 1],
            '/types/book/key/type: It must be "integer" or "string".',
            '/commands/renameBook/rejects/no_book: It must be a string.',
            '/limits/page: It must be an integer.',
            '/protocol: It must be an integer.',
        ];

        yield 'types are no object' => [['/types' => 'x'], '/types: It must be an object.'];

        yield 'no objects' => [
            ['/types/book' => [], '/commands/renameBook' => 1, '/limits' => 5],
            '/types/book: It must be an object.',
            '/types/book/key/type: There must be a string.',
            '/types/book/key/type: It must be "integer" or "string".',
            '/types/book/key/name: There must be a string.',
            '/commands/renameBook: It must be an object.',
            '/limits: It must be an object.',
        ];

        yield 'no name of the key' => [['/types/book/key/name' => null], '/types/book/key/name: There must be a string.'];

        yield 'no flag' => [['/types/book/lookup' => 1], '/types/book/lookup: It must be true or false.'];

        yield 'no schema' => [['/$defs/Money' => 'x'], '/$defs/Money: There must be a JSON Schema: an object, true or false.'];

        yield 'no version schema' => [['/types/book/version/schema' => null], '/types/book/version/schema: There must be a JSON Schema: an object, true or false.'];

        yield 'files are no list' => [['/commands/createReview/files' => 'photo'], '/commands/createReview/files: It must be a list of strings.'];

        yield 'files are no strings' => [['/commands/createReview/files' => ['photo', 1]], '/commands/createReview/files: It must be a list of strings.'];

        yield 'two kinds of a field' => [['/types/book/fields/author/many' => 'author'], '/types/book/fields/author: It must have one of: schema, one, many.'];

        yield 'no kind of a field' => [['/types/book/fields/author/one' => null], '/types/book/fields/author: It must have one of: schema, one, many.'];

        yield 'pages of one' => [['/reads/book/paged' => true], '/reads/book/paged: Only a list has pages: there must be "list": true.'];

        yield 'two kinds of a key' => [['/reads/book/keys/id/newKey' => 'book'], '/reads/book/keys/id: It must have one of: keyOf, newKey.'];

        yield 'no kind of a key' => [['/reads/book/keys/id' => ['x' => 1]], '/reads/book/keys/id: It must have one of: keyOf, newKey.'];

        yield 'names of digits' => [
            [
                '/types/1' => ['key' => ['name' => '2', 'type' => 'string'], 'fields' => ['3' => ['schema' => true]]],
                '/reads/4' => ['returns' => '1'],
                '/commands/5' => ['args' => ['type' => 'object', 'properties' => ['6' => ['type' => 'null'], 'x' => $text]], 'keys' => ['6' => ['keyOf' => '1']]],
            ],
            '/types/1: "1" must be named with letters, digits and _, and not begin with a digit.',
            '/types/1/key/name: "2" must be named with letters, digits and _, and not begin with a digit.',
            '/types/1/fields/3: "3" must be named with letters, digits and _, and not begin with a digit.',
            '/reads/4: "4" must be named with letters, digits and _, and not begin with a digit.',
            '/commands/5: "5" must be named with letters, digits and _, and not begin with a digit.',
            '/commands/5/keys/6: The argument "6" must be a string, or a list of them, with no other rule: a temporary name may be in its place.',
        ];

        yield 'an odd name' => [['/types/a~b' => ['key' => ['name' => 'id', 'type' => 'string']]], '/types/a~0b: "a~b" must be named with letters, digits and _, and not begin with a digit.'];

        yield 'arguments of another type' => [['/types/book/fields/editions/args' => [...$text, 'properties' => ['x' => $text]]], '/types/book/fields/editions/args: It must describe an object: "type": "object" and "properties".'];

        yield 'limits' => [
            ['/limits' => ['page' => 0, 'commands' => 0, 'retentionDays' => 0]],
            '/limits/page: It must be positive.',
            '/limits/commands: It must be positive.',
            '/limits/retentionDays: It must be positive.',
        ];

        yield 'names' => [
            [
                '/types/a-b' => ['key' => ['name' => '1d', 'type' => 'string'], 'version' => ['name' => 'v v', 'schema' => true], 'fields' => ['ы' => ['schema' => true]]],
                '/reads/r.r' => ['returns' => 'book'],
                "/commands/c\n" => ['x' => 1],
            ],
            '/types/a-b: "a-b" must be named with letters, digits and _, and not begin with a digit.',
            '/types/a-b/key/name: "1d" must be named with letters, digits and _, and not begin with a digit.',
            '/types/a-b/version/name: "v v" must be named with letters, digits and _, and not begin with a digit.',
            '/types/a-b/fields/ы: "ы" must be named with letters, digits and _, and not begin with a digit.',
            '/reads/r.r: "r.r" must be named with letters, digits and _, and not begin with a digit.',
            "/commands/c\n: \"c\n\" must be named with letters, digits and _, and not begin with a digit.",
        ];

        yield 'one name twice' => [
            ['/types/book/version/name' => 'id', '/types/book/fields/id' => ['schema' => true]],
            '/types/book/version/name: The key has this name already.',
            '/types/book/fields/id: It is told as the key or the version already, which always come.',
        ];

        yield 'the version among the fields' => [
            ['/types/book/fields/revision' => ['schema' => true]],
            '/types/book/fields/revision: It is told as the key or the version already, which always come.',
        ];

        yield 'no such types' => [
            ['/types/book/fields/author/one' => 'a', '/types/book/fields/editions/many' => 'b', '/reads/books/returns' => 'c', '/commands/createReview/keys/id/newKey' => 'd', '/commands/createReview/keys/book/keyOf' => 'e'],
            '/types/book/fields/author/one: There is no such type: "a".',
            '/types/book/fields/editions/many: There is no such type: "b".',
            '/reads/books/returns: There is no such type: "c".',
            '/commands/createReview/keys/book/keyOf: There is no such type: "e".',
            '/commands/createReview/keys/id/newKey: There is no such type: "d".',
        ];

        yield 'one that cannot be found' => [['/types/author/lookup' => false], '/types/book/fields/author/one: Records of "author" cannot be found by a key.'];

        yield 'references' => [
            [
                '/types/book/version/schema' => ['$ref' => '#/$defs/A'],
                '/types/book/fields/title/schema' => ['anyOf' => [['type' => 'null'], ['$ref' => '#/$defs/B']]],
                '/types/book/fields/editions/args' => ['type' => 'object', 'properties' => ['x' => ['$ref' => 'Money']]],
                '/commands/countBooks/result' => ['$ref' => '#/$defs/C'],
                '/$defs/Money/properties/amount' => ['$ref' => '#/$defs/D'],
            ],
            '/types/book/version/schema/$ref: There is no such schema: "#/$defs/A". It must be "#/$defs/" and a name.',
            '/types/book/fields/editions/args/properties/x/$ref: There is no such schema: "Money". It must be "#/$defs/" and a name.',
            '/types/book/fields/title/schema/anyOf/1/$ref: There is no such schema: "#/$defs/B". It must be "#/$defs/" and a name.',
            '/commands/countBooks/result/$ref: There is no such schema: "#/$defs/C". It must be "#/$defs/" and a name.',
            '/$defs/Money/properties/amount/$ref: There is no such schema: "#/$defs/D". It must be "#/$defs/" and a name.',
        ];

        yield 'arguments are no object' => [['/types/book/fields/editions/args' => $text], '/types/book/fields/editions/args: It must describe an object: "type": "object" and "properties".'];

        yield 'an object without properties' => [['/types/book/fields/editions/args' => ['type' => 'object']], '/types/book/fields/editions/args: It must describe an object: "type": "object" and "properties".'];

        yield 'anything for arguments' => [['/types/book/fields/editions/args' => true], '/types/book/fields/editions/args: It must describe an object: "type": "object" and "properties".'];

        yield 'properties are a list' => [['/types/book/fields/editions/args' => ['type' => 'object', 'properties' => [1]]], '/types/book/fields/editions/args: It must describe an object: "type": "object" and "properties".'];

        yield 'a key that is no argument' => [['/reads/books/keys/other' => ['keyOf' => 'book']], '/reads/books/keys/other: There is no such argument in args: "other".'];

        yield 'a file that is no argument' => [['/commands/createReview/files' => ['photo', 'other']], '/commands/createReview/files/1: There is no such argument in args: "other".'];

        yield 'a new key and a file of a read' => [
            ['/reads/books/keys/author' => ['newKey' => 'author'], '/reads/books/files' => ['author']],
            '/reads/books/keys/author: Only a command creates records.',
            '/reads/books/files/0: Only a command takes files.',
        ];

        yield 'files of a field' => [['/types/book/fields/reviews/files' => ['rating']],
            '/types/book/fields/reviews/files/0: The argument "rating" must be a string, or a list of them, with no other rule: a temporary name may be in its place.',
            '/types/book/fields/reviews/files/0: Only a command takes files.',
        ];

        yield 'a key with a pattern' => [$args([...$text, 'pattern' => '^\d+$']), $noNames];

        yield 'an integer key' => [$args(['type' => 'integer']), $noNames];

        yield 'any key' => [$args(true), $noNames];

        yield 'an integer key or null' => [$args(['type' => ['integer', 'null']]), $noNames];

        yield 'integer keys' => [$args(['type' => 'array', 'items' => ['type' => 'integer']]), $noNames];

        yield 'keys of an object' => [$args(['type' => 'object', 'items' => $text]), $noNames];

        yield 'a list of anything' => [$args(['type' => 'array']), $noNames];

        yield 'a new key or null' => [['/commands/createReview/args/properties/id' => ['type' => ['string', 'null']]], $noNew];

        yield 'new keys' => [['/commands/createReview/args/properties/id' => ['type' => 'array', 'items' => $text]], $noNew];

        $noKey = '/reads/book/key: It must be an argument that is the key of "book", and the read must give one record.';

        yield 'the key of a list' => [['/reads/book/list' => true], $noKey];

        yield 'the key is no argument' => [['/reads/book/key' => 'other'], $noKey];

        yield 'the key of another type' => [['/reads/book/keys/id/keyOf' => 'author'], $noKey];
    }

    /** @throws JsonException */
    #[DataProvider('provideAKeyMayBeNullOrAListAndHaveNotesCases')]
    public function testAKeyMayBeNullOrAListAndHaveNotes(mixed $schema): void
    {
        $json = Bookshop::with(['/reads/book/args/properties/id' => $schema]);

        self::assertJsonStringEqualsJsonString($json, Writer::write(Reader::read($json)));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function provideAKeyMayBeNullOrAListAndHaveNotesCases(): iterable
    {
        $text = ['type' => 'string', 'description' => 'Which one'];

        yield 'with a note' => [$text];

        yield 'or null' => [['type' => ['string', 'null'], 'title' => 'x']];

        yield 'null or' => [['type' => ['null', 'string']]];

        yield 'a list' => [['type' => 'array', 'items' => $text, 'maxItems' => 5]];

        yield 'a list or null' => [['type' => ['array', 'null'], 'items' => $text]];
    }

    public function testAReferenceMayHaveAnyName(): void
    {
        $document = Reader::read('{"protocol":1,"$defs":{"a/b~c":{' . self::TEXT . '},"d":{"$ref":"#/$defs/a~1b~0c"},"e":{"properties":{"$ref":{"type":"null"}}}}}');

        self::assertCount(3, $document->definitions);
    }

    /** @return list<string> */
    private static function problems(string $json): array
    {
        try {
            Reader::read($json);
        } catch (InvalidDocument $exception) {
            $texts = array_map(static fn(Problem $problem): string => $problem->text(), $exception->problems);
            self::assertSame(implode("\n", $texts), $exception->getMessage());
            self::assertTrue(array_is_list($exception->problems));

            return $texts;
        }

        return [];
    }

    /**
     * @template T of object
     *
     * @param array<string, T> $all
     *
     * @return T
     */
    private static function of(array $all, string $name): object
    {
        return $all[$name] ?? self::fail("There is no {$name}.");
    }
}
