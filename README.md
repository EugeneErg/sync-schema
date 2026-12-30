# eugene-erg/sync-schema

What a [sync](https://eugeneerg.github.io/docs/standards/sync/) server can do, as PHP objects: its types, reads and commands. Build this document, write it, read and check one, and learn whether a new version of a server breaks a front that is already out there.

```bash
composer require eugene-erg/sync-schema
```

PHP 8.3+, no dependencies. The document itself is described by [the standard](https://eugeneerg.github.io/docs/standards/sync/schema); this package knows the standard and nothing of your server, framework or validator.

## Build and write

```php
use EugeneErg\SyncSchema\{Arguments, Command, Document, Gives, JsonSchema, Key, KeyOf, KeyType, ManyField, OneField, Read, Type, ValueField, Writer};

$document = new Document(
    types: [
        'author' => new Type(new Key('id', KeyType::Integer), [
            'name' => new ValueField(JsonSchema::of(['type' => 'string'])),
            'books' => new ManyField('book', isPaged: true),
        ]),
        'book' => new Type(new Key('id', KeyType::Integer), [
            'title' => new ValueField(JsonSchema::of(['type' => 'string'])),
            'author' => new OneField('author'),
        ]),
    ],
    reads: [
        'books' => new Read('book', Gives::Page),
    ],
    commands: [
        'renameBook' => new Command(
            new Arguments(
                JsonSchema::of([
                    'type' => 'object',
                    'properties' => ['id' => ['type' => 'string'], 'title' => ['type' => 'string', 'maxLength' => 200]],
                    'required' => ['id', 'title'],
                    'additionalProperties' => false,
                ]),
                keys: ['id' => new KeyOf('book')],
            ),
            rejections: ['title_taken' => 'There is such a title already.'],
        ),
    ],
);

$json = Writer::write($document);
```

The same document is always the same text, so it can be kept in git and looked at in a diff.

A key among the arguments is always a plain string, even when the keys of the type are integers: the name of a record that is not created yet may stand in its place.

## Read and check

```php
use EugeneErg\SyncSchema\{Check, InvalidDocument, Reader};

try {
    $document = Reader::read($json);
} catch (InvalidDocument $exception) {
    foreach ($exception->problems as $problem) {
        echo $problem->pointer, ' ', $problem->message, "\n";
        // /types/book/fields/author/one There is no such type: "autor".
    }
}

Check::problems($document);   // the same check for a document you have built
```

All problems come at once, each with a JSON Pointer to its place. Fields the package does not know are passed over, because a newer server may tell more.

## Compare two versions

```php
use EugeneErg\SyncSchema\Compatibility;

foreach (Compatibility::breaks(old: $released, new: $document) as $problem) {
    echo $problem->text(), "\n";
    // /commands/renameBook/args/properties/title: What was taken is not: maxLength: 200 is not within 100.
    // /types/book/fields/title/schema: The front is not ready for it: type: null is not among string.
}
```

An empty list means that a front made for the old version goes on working. What the front sends may only be allowed more, and what it gets may only be promised more strictly:

| Fine | Breaks |
|---|---|
| a new type, field, read or command | one of them is gone or gives something else |
| a new argument that may be left out | a new argument that must be given |
| `maxLength` of an argument grows | `maxLength` of an argument shrinks |
| an answer is never null any more | an answer may be null, or has a new value in its `enum` |
| a hidden field is seen by all | a field may be hidden |

JSON Schemas are compared by what they allow, and not by their text: `$ref`, `anyOf`, `enum`, types, bounds, items and fields are understood. A keyword that is not understood must stay the same. So the comparison may call a harmless change a break, for example when a `pattern` is written in another way.

## What is promised

Only a major version changes the classes without `@internal`: their methods and the names of the parameters, and what the same document is written as. A class of a document may get new parameters at the end, all with defaults: give them by their names. `Gives` and `KeyType` get no new cases, and the kinds of a `Field` are the three there are. `Compatibility` may learn to see more breaks and more harmless changes. The texts of the problems may change.

## License

MIT
