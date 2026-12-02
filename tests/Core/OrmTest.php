<?php

declare(strict_types=1);

namespace Tests\Core;

use Core\Db\Aggregate;
use Core\Db\DB;
use Core\Db\DoesNotExist;
use Core\Db\F;
use Core\Db\FieldError;
use Core\Db\IntegrityError;
use Core\Db\MultipleObjectsReturned;
use Core\Db\Q;
use Tests\Fixtures\Author;
use Tests\Fixtures\Book;
use Tests\TestCase;

final class OrmTest extends TestCase
{
    private Author $somchai;
    private Author $suda;

    protected function setUp(): void
    {
        parent::setUp();
        $this->somchai = Author::create(['name' => 'Somchai', 'email' => 'somchai@example.com', 'rating' => '4.5']);
        $this->suda = Author::create(['name' => 'Suda', 'email' => null, 'active' => false, 'rating' => '3.25']);
        Book::create(['author' => $this->somchai, 'title' => 'กระเป๋าแบรนด์เนม 101', 'price' => '1500.50', 'pages' => 120, 'status' => 'published', 'published' => '2026-11-13']);
        Book::create(['author' => $this->somchai, 'editor' => $this->suda, 'title' => 'Watch Guide', 'price' => '899.00', 'pages' => 80]);
        Book::create(['author_id' => $this->suda->pk, 'title' => 'Leather Care', 'price' => '250', 'pages' => null, 'status' => 'published']);
    }

    public function testCreateAssignsPrimaryKeyAndDefaults(): void
    {
        $this->assertIsInt($this->somchai->pk);
        $this->assertTrue($this->somchai->exists);
        $this->assertTrue($this->somchai->active);
        $this->assertSame('4.50', $this->somchai->rating);
        $this->assertSame('UTC', $this->somchai->created_at->getTimezone()->getName());
        $book = new Book(['title' => 'x']);
        $this->assertSame('draft', $book->status);
        $this->assertSame([], $book->meta);
    }

    public function testRoundTripOfTypes(): void
    {
        $sold = new \DateTimeImmutable('2026-11-13 09:30:15', new \DateTimeZone('Asia/Bangkok'));
        $b = Book::create([
            'author' => $this->suda, 'title' => 'Types', 'price' => '12.345', 'sold_at' => $sold,
            'meta' => ['brand' => 'Chanel', 'checks' => [1, 2], 'ราคา' => 1.5], 'request_key' => 'AAAAAAAA-1111-4111-8111-000000000000',
        ]);
        $fresh = Book::objects()->get(['pk' => $b->pk]);
        $this->assertSame('12.35', $fresh->price, 'ROUND_HALF_UP to 2 places');
        $this->assertSame('2026-11-13 02:30:15', $fresh->sold_at->format('Y-m-d H:i:s'), 'stored as UTC');
        $this->assertSame('2026-11-13 09:30', localtime_of($fresh->sold_at)->format('Y-m-d H:i'));
        $this->assertSame(['brand' => 'Chanel', 'checks' => [1, 2], 'ราคา' => 1.5], $fresh->meta);
        $this->assertSame('aaaaaaaa-1111-4111-8111-000000000000', $fresh->request_key);
        $this->assertNull($fresh->pages);
        $this->assertSame('2026-11-13', Book::objects()->get(['title' => 'กระเป๋าแบรนด์เนม 101'])->published->format('Y-m-d'));
    }

    public function testLookups(): void
    {
        $titles = fn ($qs) => array_map(fn ($b) => $b->title, $qs->orderBy('title')->toList());
        $this->assertSame(['Watch Guide'], $titles(Book::objects()->filter(['title__icontains' => 'watch'])));
        $this->assertSame([], $titles(Book::objects()->filter(['title__contains' => 'watch'])), 'contains is case-sensitive');
        $this->assertSame(['Watch Guide'], $titles(Book::objects()->filter(['title__iexact' => 'WATCH GUIDE'])));
        $this->assertSame(['Leather Care', 'Watch Guide'], $titles(Book::objects()->filter(['price__lt' => '1000'])));
        $this->assertSame(['Watch Guide', 'กระเป๋าแบรนด์เนม 101'], $titles(Book::objects()->filter(['price__gte' => '899'])));
        $this->assertSame(['Leather Care'], $titles(Book::objects()->filter(['pages__isnull' => true])));
        $this->assertSame(['Watch Guide'], $titles(Book::objects()->filter(['pages__range' => [50, 100]])));
        $this->assertSame(['Leather Care', 'Watch Guide'], $titles(Book::objects()->filter(Q::any(['pages__in' => [80, 999]], ['pages__isnull' => true]))));
        $this->assertSame([], Book::objects()->filter(['pk__in' => []])->toList());
        $this->assertSame(['กระเป๋าแบรนด์เนม 101'], $titles(Book::objects()->filter(['title__startswith' => 'กระเป๋า'])));
        $this->assertSame([], $titles(Book::objects()->filter(['title__icontains' => '%'])), 'LIKE wildcards are escaped');
    }

    public function testExactComparisonLikePostgresButLanguageSorting(): void
    {
        Author::create(['name' => 'Hermes']);
        Author::create(['name' => 'Hermès']);
        Author::create(['name' => 'อัญชลี']);
        Author::create(['name' => 'กมล']);
        $this->assertSame(1, Author::objects()->filter(['name' => 'Hermes'])->count(), 'accent-sensitive');
        $this->assertSame(0, Author::objects()->filter(['name' => 'hermes'])->count(), 'case-sensitive');
        $this->assertSame(1, Author::objects()->filter(['name__iexact' => 'hermes'])->count());
        $this->assertSame(2, Author::objects()->filter(['name__istartswith' => 'HERM'])->count());
        $this->assertSame(0, Author::objects()->filter(['name__startswith' => 'herm'])->count());
        $names = Author::objects()->filter(['name__in' => ['Somchai', 'suda', 'Suda', 'กมล', 'อัญชลี']])->valuesList('name');
        $this->assertSame(['Somchai', 'Suda', 'กมล', 'อัญชลี'], $names, 'Meta ordering by name, case-insensitive language order');
    }

    public function testRelationsAndTraversal(): void
    {
        $somchaiBooks = Book::objects()->filter(['author' => $this->somchai])->count();
        $this->assertSame(2, $somchaiBooks);
        $this->assertSame(2, Book::objects()->filter(['author__email__icontains' => 'SOMCHAI'])->count());
        $this->assertSame(2, Book::objects()->filter(['author__id' => $this->somchai->pk])->count());
        $this->assertSame(1, Book::objects()->filter(['author__active' => false])->count());
        $this->assertSame(1, Book::objects()->filter(['editor__name' => 'Suda'])->count());

        $book = Book::objects()->get(['title' => 'Watch Guide']);
        $this->assertSame('Somchai', $book->author->name);
        $this->assertSame('Suda', $book->editor->name);
        $this->assertNull(Book::objects()->get(['title' => 'Leather Care'])->editor);
    }

    public function testSelectRelatedAvoidsExtraQueries(): void
    {
        $conn = DB::connection();
        $conn->logQueries = true;
        $conn->queryLog = [];
        $books = Book::objects()->selectRelated('author', 'editor')->toList();
        foreach ($books as $b) {
            $b->author->name;
            $b->editor?->name;
        }
        $conn->logQueries = false;
        $this->assertCount(3, $conn->queryLog, '1 for books + 1 per relation');
    }

    public function testExcludeKeepsNullRowsLikeDjango(): void
    {
        // pages: 120, 80, NULL. exclude(pages=80) keeps the NULL row.
        $this->assertSame(2, Book::objects()->exclude(['pages' => 80])->count());
        $this->assertSame(1, Book::objects()->exclude(['pages__isnull' => true])->exclude(['pages' => 80])->count());
    }

    public function testQObjects(): void
    {
        $qs = Book::objects()->filter(Q::of(['status' => 'published'])->and(Q::any(['pages__gt' => 100], ['author' => $this->suda])));
        $this->assertSame(2, $qs->count());
        $this->assertSame(1, Book::objects()->filter(Q::of(['status' => 'published'])->not())->count());
    }

    public function testOrderingFirstLast(): void
    {
        $this->assertSame('Somchai', Author::objects()->first()->name, 'Meta ordering by name');
        $this->assertSame('Suda', Author::objects()->last()->name);
        $this->assertSame('กระเป๋าแบรนด์เนม 101', Book::objects()->orderBy('-price')->first()->title);
        $this->assertSame('Leather Care', Book::objects()->orderBy('author__name', 'title')->last()->title);
        $this->assertCount(1, Book::objects()->orderBy('title')->slice(1, 1)->toList());
        $this->assertSame('Watch Guide', Book::objects()->orderBy('title')->slice(1, 1)->first()->title);
    }

    public function testGetErrors(): void
    {
        $this->expectException(DoesNotExist::class);
        Book::objects()->get(['title' => 'nope']);
    }

    public function testGetMultiple(): void
    {
        $this->expectException(MultipleObjectsReturned::class);
        Book::objects()->get(['author' => $this->somchai]);
    }

    public function testUnknownFieldRaises(): void
    {
        $this->expectException(FieldError::class);
        Book::objects()->filter(['nope' => 1])->toList();
    }

    public function testUpdateWithFAndDelete(): void
    {
        $n = Book::objects()->filter(['author' => $this->somchai])->update(['price' => F::of('price')->add('100.25')]);
        $this->assertSame(2, $n);
        $this->assertSame('999.25', Book::objects()->get(['title' => 'Watch Guide'])->price);
        $this->assertSame(1, Book::objects()->filter(['author__name' => 'Suda'])->update(['status' => 'draft']));
        $this->assertSame(1, Book::objects()->filter(['pages__lt' => F::of('pages')->add(1), 'pages' => 80])->count());
        $this->assertSame(1, Book::objects()->filter(['title' => 'Watch Guide'])->delete());
        $this->assertSame(2, Book::objects()->count());
    }

    public function testSaveUpdateFieldsAndAutoNow(): void
    {
        $a = Author::objects()->get(['name' => 'Suda']);
        $before = $a->updated_at;
        usleep(2000);
        $a->rating = '5';
        $a->name = 'NOT SAVED';
        $a->save(['rating']);
        $fresh = Author::objects()->get(['pk' => $a->pk]);
        $this->assertSame('5.00', $fresh->rating);
        $this->assertSame('Suda', $fresh->name);
        $this->assertGreaterThan($before, $fresh->updated_at, 'auto_now always refreshed');
    }

    public function testAggregatesAndAnnotate(): void
    {
        $agg = Book::objects()->aggregate([
            'total' => Aggregate::sum('price'),
            'n' => Aggregate::count(),
            'max_pages' => Aggregate::max('pages'),
            'published_total' => Aggregate::sum('price', ['status' => 'published']),
        ]);
        $this->assertSame(['total' => '2649.50', 'n' => 3, 'max_pages' => 120, 'published_total' => '1750.50'], $agg);

        $rows = Book::objects()->annotate(['n' => Aggregate::count(), 'sum' => Aggregate::sum('price')])->orderBy('author__name')->values('author__name');
        $this->assertSame([
            ['author__name' => 'Somchai', 'n' => 2, 'sum' => '2399.50'],
            ['author__name' => 'Suda', 'n' => 1, 'sum' => '250.00'],
        ], $rows);

        $this->assertSame(['published', 'draft'], array_values(array_unique(Book::objects()->orderBy('-status')->valuesList('status'))));
        $none = Book::objects()->none()->aggregate(['n' => Aggregate::count(), 's' => Aggregate::sum('price')]);
        $this->assertSame(['n' => 0, 's' => null], $none);
    }

    public function testDateTransformsUseLocalTime(): void
    {
        // 2026-11-13 23:30 Bangkok is 16:30 UTC same day; 2026-11-14 00:30 Bangkok is 17:30 UTC on 13th.
        Book::objects()->filter(['title' => 'Watch Guide'])->update(['sold_at' => new \DateTimeImmutable('2026-11-14 00:30', new \DateTimeZone('Asia/Bangkok'))]);
        $this->assertSame(1, Book::objects()->filter(['sold_at__date' => '2026-11-14'])->count());
        $this->assertSame(0, Book::objects()->filter(['sold_at__date' => '2026-11-13'])->count());
        $this->assertSame(1, Book::objects()->filter(['sold_at__year' => 2026, 'sold_at__month' => 11])->count());
        $this->assertSame(1, Book::objects()->filter(['sold_at__date__gte' => '2026-11-14'])->count());
    }

    public function testGetOrCreateAndUpdateOrCreate(): void
    {
        [$a, $created] = Author::objects()->getOrCreate(['name' => 'Somchai']);
        $this->assertFalse($created);
        $this->assertSame($this->somchai->pk, $a->pk);
        [$b, $created] = Author::objects()->getOrCreate(['email__iexact' => 'new@example.com'], ['name' => 'New']);
        $this->assertTrue($created);
        $this->assertSame('new@example.com', $b->email);
        [$c, $created] = Author::objects()->updateOrCreate(['email' => 'new@example.com'], ['rating' => '1.10']);
        $this->assertFalse($created);
        $this->assertSame('1.10', Author::objects()->get(['pk' => $c->pk])->rating);
    }

    public function testIntegrityError(): void
    {
        $this->expectException(IntegrityError::class);
        DB::atomic(fn () => Author::create(['name' => 'Dup', 'email' => 'somchai@example.com']));
    }

    public function testCheckConstraint(): void
    {
        $this->expectException(IntegrityError::class);
        DB::atomic(fn () => Book::create(['author' => $this->suda, 'title' => 'neg', 'price' => '-1']));
    }

    public function testCascadeAndSetNull(): void
    {
        $this->suda->delete();
        $this->assertSame(0, Book::objects()->filter(['title' => 'Leather Care'])->count(), 'CASCADE');
        $this->assertNull(Book::objects()->get(['title' => 'Watch Guide'])->editor_id, 'SET NULL');
    }

    public function testAtomicRollbackWithSavepoint(): void
    {
        try {
            DB::atomic(function (): void {
                Author::create(['name' => 'Inside']);
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException) {
        }
        $this->assertFalse(Author::objects()->filter(['name' => 'Inside'])->exists());

        DB::atomic(function (): void {
            Author::create(['name' => 'Outer']);
            try {
                DB::atomic(function (): void {
                    Author::create(['name' => 'Inner']);
                    throw new \RuntimeException('inner fails');
                });
            } catch (\RuntimeException) {
            }
        });
        $this->assertTrue(Author::objects()->filter(['name' => 'Outer'])->exists());
        $this->assertFalse(Author::objects()->filter(['name' => 'Inner'])->exists());
    }

    public function testSelectForUpdateSql(): void
    {
        [$sql] = Book::objects()->filter(['pk' => 1])->selectForUpdate()->toSql();
        $this->assertStringEndsWith('FOR UPDATE', $sql);
        $this->assertCount(1, DB::atomic(fn () => Author::objects()->filter(['pk' => $this->suda->pk])->selectForUpdate()->toList()));
    }

    public function testRefreshAndDisplay(): void
    {
        $b = Book::objects()->get(['title' => 'Watch Guide']);
        Book::objects()->filter(['pk' => $b->pk])->update(['status' => 'published']);
        $this->assertSame('draft', $b->status);
        $b->refreshFromDb();
        $this->assertSame('published', $b->status);
        $this->assertSame('เผยแพร่', $b->display('status'));
    }
}
