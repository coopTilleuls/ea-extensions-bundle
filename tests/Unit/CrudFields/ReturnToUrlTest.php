<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Unit\CrudFields;

use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\ReturnToUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ReturnToUrlTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function urls(): iterable
    {
        yield 'path' => ['/admin/host?page=2#tab', true];
        yield 'absolute URL' => ['https://evil.example/admin', false];
        yield 'protocol-relative URL' => ['//evil.example/admin', false];
        yield 'backslash trick' => ['/\\evil.example', false];
        yield 'tab trick' => ["/\t/evil.example", false];
        yield 'line feed trick' => ["/\n/evil.example", false];
        yield 'carriage return trick' => ["/\r/evil.example", false];
        yield 'null byte' => ["/admin\0", false];
        yield 'space' => ['/ /evil.example', false];
        yield 'encoded characters stay allowed' => ['/admin/host?filters%5Btitle%5D=a%20b#tab', true];
        yield 'relative path' => ['admin/host', false];
        yield 'array' => [['/admin'], false];
    }

    #[DataProvider('urls')]
    public function testOnlyPathsOnTheCurrentHostAreSafe(mixed $url, bool $safe): void
    {
        self::assertSame($safe, ReturnToUrl::isSafe($url));
    }

    public function testEmbedStateIsStoredUnderItsKeyKeepingTheOtherEmbedsAndTheFragment(): void
    {
        $url = ReturnToUrl::withEmbedState('/host?page=2&embeds[Other][page]=4#tab-related', 'Related', ['page' => '3']);

        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        self::assertSame(['page' => '2', 'embeds' => ['Other' => ['page' => '4'], 'Related' => ['page' => '3']]], $query);
        self::assertSame('tab-related', parse_url($url, \PHP_URL_FRAGMENT));
    }

    public function testAnEmptyEmbedStateRemovesThePreviousOne(): void
    {
        self::assertSame('/host?page=2#tab', ReturnToUrl::withEmbedState('/host?page=2&embeds[Related][page]=3#tab', 'Related', []));
    }

    public function testEmbedStateOnlyKeepsListParameters(): void
    {
        $request = new Request(['embeds' => ['Related' => ['page' => '3', 'itemsPerPage' => '20', 'cleanLayout' => '0', 'entityId' => '1']]]);

        self::assertSame(['page' => '3', 'itemsPerPage' => '20'], ReturnToUrl::embedState($request, 'Related', 'itemsPerPage'));
        self::assertSame(['page' => '3'], ReturnToUrl::embedState($request, 'Related'));
        self::assertSame([], ReturnToUrl::embedState(new Request(['embeds' => 'not-an-array']), 'Related'));
    }
}
