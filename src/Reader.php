<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

use ArrayObject;
use JsonException;
use stdClass;

/** Reads a document and refuses a wrong one. What it does not know, it passes over: a newer server may tell more. */
final class Reader
{
    /** @throws InvalidDocument with all that is wrong */
    public static function read(string $json): Document
    {
        try {
            $data = json_decode($json, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidDocument([new Problem('', "It is not JSON: {$exception->getMessage()}.")]);
        }

        if (!$data instanceof stdClass) {
            throw new InvalidDocument([new Problem('', 'It must be an object.')]);
        }

        /** @var ArrayObject<string, Problem> $problems */
        $problems = new ArrayObject();
        $root = new Node($problems, '', $data);
        $limits = $root->at('limits');
        $usual = new Document();

        if (!$root->at('protocol')->isThere()) {
            $root->at('protocol')->wrong('There must be the version of the protocol.');
        }

        $document = new Document(
            $root->at('types')->all(self::type(...)),
            $root->at('reads')->all(self::readMethod(...)),
            $root->at('commands')->all(self::command(...)),
            $root->at('$defs')->all(static fn(Node $node): JsonSchema => $node->schema()),
            new Limits(
                $limits->at('page')->number($usual->limits->page),
                $limits->at('commands')->number($usual->limits->commands),
                $limits->at('retentionDays')->number($usual->limits->retentionDays),
            ),
            $root->at('protocol')->number($usual->protocol),
        );
        // what could not be read has something else in its place, so nothing is said of the whole then
        $all = $problems->count() > 0 ? array_values($problems->getArrayCopy()) : Check::problems($document);

        return $all === [] ? $document : throw new InvalidDocument($all);
    }

    private static function type(Node $node): Type
    {
        $key = $node->at('key');
        $keyType = KeyType::tryFrom($key->at('type')->text());

        if ($keyType === null) {
            $key->at('type')->wrong('It must be "integer" or "string".');
        }

        $version = $node->at('version');

        return new Type(
            new Key($key->at('name')->text(), $keyType ?? KeyType::String),
            $node->at('fields')->all(self::field(...)),
            $version->isThere() ? new Version($version->at('name')->text(), $version->at('schema')->schema()) : null,
            $node->at('lookup')->flag(true),
            $node->at('description')->textOrNull(),
            $node->at('deprecated')->flag(),
        );
    }

    private static function field(Node $node): Field
    {
        $isHidden = $node->at('hidden')->flag();
        $description = $node->at('description')->textOrNull();
        $isDeprecated = $node->at('deprecated')->flag();
        $kinds = array_keys(array_filter(['schema' => $node->at('schema')->isThere(), 'one' => $node->at('one')->isThere(), 'many' => $node->at('many')->isThere()]));

        if (\count($kinds) !== 1) {
            $node->wrong('It must have one of: schema, one, many.');
        }

        return match ($kinds) {
            ['one'] => new OneField($node->at('one')->text(), $isHidden, $description, $isDeprecated),
            ['many'] => new ManyField($node->at('many')->text(), $node->at('paged')->flag(), self::arguments($node), $isHidden, $description, $isDeprecated),
            ['schema'] => new ValueField($node->at('schema')->schema(), $isHidden, $description, $isDeprecated),
            default => new ValueField(new JsonSchema(new stdClass())),
        };
    }

    private static function readMethod(Node $node): Read
    {
        $isList = $node->at('list')->flag();
        $isPaged = $node->at('paged')->flag();

        if ($isPaged && !$isList) {
            $node->at('paged')->wrong('Only a list has pages: there must be "list": true.');
        }

        return new Read(
            $node->at('returns')->text(),
            match (true) {
                $isPaged => Gives::Page,
                $isList => Gives::List,
                default => Gives::One,
            },
            self::arguments($node),
            $node->at('key')->textOrNull(),
            $node->at('description')->textOrNull(),
            $node->at('deprecated')->flag(),
        );
    }

    private static function command(Node $node): Command
    {
        $result = $node->at('result');

        return new Command(
            self::arguments($node),
            $result->isThere() ? $result->schema() : null,
            $node->at('anyVersion')->flag(),
            $node->at('replaceable')->flag(),
            $node->at('rejects')->all(static fn(Node $reason): string => $reason->text()),
            $node->at('description')->textOrNull(),
            $node->at('deprecated')->flag(),
        );
    }

    private static function arguments(Node $around): Arguments
    {
        $schema = $around->at('args');

        return new Arguments(
            $schema->isThere() ? $schema->schema() : null,
            $around->at('keys')->all(self::key(...)),
            $around->at('files')->texts(),
        );
    }

    private static function key(Node $node): KeyOf|NewKey
    {
        $isOld = $node->at('keyOf')->isThere();

        if ($isOld === $node->at('newKey')->isThere()) {
            $node->wrong('It must have one of: keyOf, newKey.');

            return new KeyOf('');
        }

        return $isOld
            ? new KeyOf($node->at('keyOf')->text(), $node->at('reference')->flag())
            : new NewKey($node->at('newKey')->text(), $node->at('fromClient')->flag());
    }
}
