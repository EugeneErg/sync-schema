<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema\Tests;

use EugeneErg\SyncSchema\Compatibility;
use EugeneErg\SyncSchema\Problem;
use EugeneErg\SyncSchema\Reader;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\SyncSchema')]
final class CompatibilityTest extends TestCase
{
    /**
     * @param array<string, mixed> $changes
     *
     * @throws JsonException
     */
    #[DataProvider('provideAFrontStaysAliveCases')]
    public function testAFrontStaysAlive(array $changes): void
    {
        self::assertSame([], self::breaks($changes));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function provideAFrontStaysAliveCases(): iterable
    {
        $text = ['type' => 'string'];

        yield 'nothing' => [[]];

        yield 'something new' => [[
            '/types/shop' => ['key' => ['name' => 'id', 'type' => 'string'], 'fields' => ['name' => ['schema' => $text]]],
            '/types/book/fields/pages' => ['schema' => ['type' => 'integer']],
            '/types/author/version' => ['name' => 'v', 'schema' => true],
            '/reads/shops' => ['returns' => 'shop', 'list' => true],
            '/commands/close' => ['x' => 1],
            '/commands/createReview/result' => $text,
            '/commands/renameBook/rejects/closed' => 'It is closed.',
        ]];

        yield 'larger limits and another page' => [['/limits' => ['page' => 1, 'commands' => 101, 'retentionDays' => 31]]];

        yield 'words' => [['/types/book/description' => 'x', '/types/book/deprecated' => true, '/types/book/fields/title/schema/description' => 'x', '/commands/renameBook/args/properties/title/title' => 'x']];

        yield 'a field that is always seen' => [['/types/book/fields/cost/hidden' => null]];

        yield 'a new argument that may be left out' => [['/commands/renameBook/args/properties/note' => $text, '/reads/books/args/properties/shop' => $text, '/reads/books/keys/shop' => ['keyOf' => 'author']]];

        yield 'a new file that may be left out' => [['/commands/renameBook/args/properties/cover' => $text, '/commands/renameBook/files' => ['cover']]];

        yield 'arguments where there were none' => [['/commands/countBooks/args' => ['type' => 'object', 'properties' => ['genre' => $text]], '/commands/countBooks/keys/genre' => ['keyOf' => 'author']]];

        yield 'an argument need not be given' => [['/commands/renameBook/args/required' => ['id']]];

        yield 'a wider argument' => [['/commands/renameBook/args/properties/title' => ['type' => ['string', 'null'], 'maxLength' => 300]]];

        yield 'a key that may be any reference now' => [['/commands/renameBook/keys/id/reference' => true]];

        yield 'a command that is replaceable now, of any version' => [['/commands/createReview/replaceable' => true, '/commands/createReview/anyVersion' => true]];

        yield 'a narrower answer' => [['/types/book/fields/title/schema/maxLength' => 5, '/$defs/Money/properties/amount/minimum' => 0]];

        yield 'found by a key now' => [['/types/review/lookup' => true]];
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @throws JsonException
     */
    #[DataProvider('provideAFrontBreaksCases')]
    public function testAFrontBreaks(array $changes, string ...$expected): void
    {
        self::assertSame(array_values($expected), self::breaks($changes));
    }

    /** @return iterable<string, non-empty-list<array<string, mixed>|string>> */
    public static function provideAFrontBreaksCases(): iterable
    {
        $text = ['type' => 'string'];
        $kind = 'It is of another kind: a value, one record, a list and pages are selected in different ways.';
        $key = 'The client treats it as another key.';

        yield 'the protocol' => [['/protocol' => 2], '/protocol: It was 1 and is 2.'];

        yield 'limits' => [['/limits' => ['page' => 200, 'commands' => 99, 'retentionDays' => 29]], '/limits/commands: It was 100 and is 99.', '/limits/retentionDays: It was 30 and is 29.'];

        yield 'what is gone' => [
            ['/types/book/fields/title' => null, '/types/book/fields/cost' => null, '/reads/book' => null, '/reads/books' => null, '/commands/renameBook' => null],
            '/types/book/fields/cost: It is gone.',
            '/types/book/fields/title: It is gone.',
            '/reads/book: It is gone.',
            '/reads/books: It is gone.',
            '/commands/renameBook: It is gone.',
        ];

        yield 'a type is gone' => [['/types/edition' => null, '/types/book/fields/editions/many' => 'author'], "/types/book/fields/editions: {$kind}", '/types/edition: It is gone.'];

        yield 'the name of the key' => [['/types/author/key/name' => 'uid'], '/types/author/key: It is another key.'];

        yield 'the type of the key' => [['/types/author/key/type' => 'string'], '/types/author/key: It is another key.'];

        yield 'no lookup' => [['/types/edition/lookup' => false], '/types/edition/lookup: Its records can no longer be found by a key.'];

        yield 'no version' => [['/types/book/version' => null], '/types/book/version: It is gone.'];

        yield 'another version' => [['/types/book/version/name' => 'v'], '/types/book/version: It is gone.'];

        yield 'the version of another type' => [['/types/book/version/schema' => $text], '/types/book/version/schema: The front is not ready for it: type: string is not among integer.'];

        yield 'a field is hidden' => [['/types/book/fields/author/hidden' => true], '/types/book/fields/author: It may be hidden now.'];

        yield 'a value may be null' => [['/types/book/fields/title/schema/type' => ['string', 'null']], '/types/book/fields/title/schema: The front is not ready for it: type: null is not among string.'];

        yield 'what a reference leads to' => [['/$defs/Money/required' => ['amount']], '/types/book/fields/price/schema/properties/currency: The front is not ready for it: it may be left out, and must not be.'];

        yield 'one of another type' => [['/types/book/fields/author/one' => 'review'], "/types/book/fields/author: {$kind}"];

        yield 'one and many' => [['/types/book/fields/author' => ['many' => 'author']], "/types/book/fields/author: {$kind}"];

        yield 'a value and one' => [['/types/book/fields/title' => ['one' => 'author']], "/types/book/fields/title: {$kind}"];

        yield 'pages' => [['/types/book/fields/editions/paged' => true], "/types/book/fields/editions: {$kind}"];

        yield 'an argument of a field' => [
            ['/types/book/fields/reviews/args/properties/rating/maximum' => 4],
            '/types/book/fields/reviews/args/properties/rating: What was taken is not: maximum: 5 is not within 4.',
        ];

        yield 'a read gives something else' => [['/reads/books/returns' => 'author'], '/reads/books: It gives something else.'];

        yield 'a read gives a list' => [['/reads/books/paged' => null], '/reads/books: It gives something else.'];

        yield 'an argument is gone' => [
            ['/reads/books/args/properties/genre' => null],
            '/reads/books/args/properties/genre: What was taken is not: nothing is allowed there now.',
        ];

        yield 'all the arguments are gone' => [
            ['/commands/renameBook/args' => null, '/commands/renameBook/keys' => null],
            '/commands/renameBook/args/properties/id: What was taken is not: nothing is allowed there now.',
            '/commands/renameBook/args/properties/title: What was taken is not: nothing is allowed there now.',
            "/commands/renameBook/keys/id: {$key}",
        ];

        yield 'a new argument that must be given' => [
            ['/commands/renameBook/args/properties/why' => $text, '/commands/renameBook/args/required' => ['id', 'title', 'why']],
            '/commands/renameBook/args/properties/why: What was taken is not: it may be left out, and must not be.',
        ];

        yield 'a new argument of a command that had none' => [
            ['/commands/countBooks/args' => ['type' => 'object', 'properties' => ['genre' => $text], 'required' => ['genre']]],
            '/commands/countBooks/args/properties/genre: What was taken is not: it may be left out, and must not be.',
        ];

        yield 'a stricter argument' => [
            ['/commands/renameBook/args/properties/title/maxLength' => 100],
            '/commands/renameBook/args/properties/title: What was taken is not: maxLength: 200 is not within 100.',
        ];

        yield 'the key of another type' => [['/commands/renameBook/keys/id/keyOf' => 'author'], "/commands/renameBook/keys/id: {$key}"];

        yield 'a key of a new record' => [['/commands/renameBook/keys/id' => ['newKey' => 'book']], "/commands/renameBook/keys/id: {$key}"];

        yield 'no key any more' => [['/commands/renameBook/keys' => null], "/commands/renameBook/keys/id: {$key}"];

        yield 'no reference' => [['/commands/createReview/keys/book/reference' => null], "/commands/createReview/keys/book: {$key}"];

        yield 'no new record' => [['/commands/createReview/keys/id' => ['keyOf' => 'review']], "/commands/createReview/keys/id: {$key}"];

        yield 'a new record of another type' => [['/commands/createReview/keys/id/newKey' => 'book'], "/commands/createReview/keys/id: {$key}"];

        yield 'the client gives the key' => [['/commands/createReview/keys/id/fromClient' => true], "/commands/createReview/keys/id: {$key}"];

        yield 'an argument is a key now' => [
            ['/reads/books/keys/genre' => ['keyOf' => 'author'], '/reads/books/args/properties/shop' => $text, '/reads/books/keys/shop' => ['keyOf' => 'author']],
            '/reads/books/args/properties/genre: It is a key now.',
        ];

        yield 'no file' => [['/commands/createReview/files' => null], '/commands/createReview/args/properties/photo: It was a file and is not, or is a file now.'];

        yield 'a file' => [['/commands/renameBook/args/properties/title' => $text, '/commands/renameBook/files' => ['title']], '/commands/renameBook/args/properties/title: It was a file and is not, or is a file now.'];

        yield 'not replaceable' => [['/commands/renameBook/replaceable' => null], '/commands/renameBook/replaceable: Commands that were not sent would still be replaced, and lost.'];

        yield 'another result' => [['/commands/countBooks/result' => $text], '/commands/countBooks/result: The front is not ready for it: type: string is not among integer.'];

        yield 'no result' => [['/commands/countBooks/result' => null], '/commands/countBooks/result: The front is not ready for it: type: null is not among integer.'];
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return list<string>
     *
     * @throws JsonException
     */
    private static function breaks(array $changes): array
    {
        $new = Reader::read(Bookshop::with($changes));
        $old = Reader::read(Bookshop::with(isset($changes['/types/review/lookup']) ? ['/types/review/lookup' => false] : []));

        return array_map(static fn(Problem $problem): string => $problem->text(), Compatibility::breaks($old, $new));
    }
}
