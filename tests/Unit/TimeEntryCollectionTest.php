<?php

declare(strict_types=1);

namespace Tests\Unit;

use DateTimeImmutable;
use Igancev\WorkReporter\Duration;
use Igancev\WorkReporter\TimeEntry;
use Igancev\WorkReporter\TimeEntryCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimeEntryCollection::class)]
class TimeEntryCollectionTest extends TestCase
{
    public function testAllReturnsAllItems(): void
    {
        // Arrange
        $entries = [
            new TimeEntry('T1', Duration::fromMinutes(60), 'Dev', new DateTimeImmutable('2023-01-01')),
            new TimeEntry('T2', Duration::fromMinutes(30), 'Meeting', new DateTimeImmutable('2023-01-01')),
        ];

        // Act
        $collection = new TimeEntryCollection($entries);

        // Assert
        $this->assertCount(2, $collection->all());
        $this->assertSame($entries, $collection->all());
    }

    public function testFilterByMinDurationPreservesQualifyingEntriesInOrder(): void
    {
        // Arrange
        $date = new DateTimeImmutable('2023-01-01');
        $above = new TimeEntry('T1', Duration::fromMinutes(15), 'Dev', $date);
        $below = new TimeEntry('T1', Duration::fromMinutes(5), 'Dev', $date);
        $equal = new TimeEntry('T1', Duration::fromMinutes(10), 'Dev', $date);
        $entries = [$above, $below, $equal];
        $collection = new TimeEntryCollection($entries);

        // Act
        $filtered = $collection->filterByMinDuration(Duration::fromMinutes(10));

        // Assert
        $this->assertNotSame($collection, $filtered);
        $this->assertSame($entries, $collection->all());
        $this->assertSame([$above, $equal], $filtered->all());
    }

    public function testFilterByMinDurationHandlesEmptyCollection(): void
    {
        // Arrange
        $collection = new TimeEntryCollection([]);

        // Act
        $filtered = $collection->filterByMinDuration(Duration::fromMinutes(10));

        // Assert
        $this->assertSame([], $filtered->all());
    }

    public function testFilterByMinDurationExcludesAllShortEntries(): void
    {
        // Arrange
        $collection = new TimeEntryCollection([
            new TimeEntry('T1', Duration::fromMinutes(5), 'Dev', new DateTimeImmutable('2023-01-01')),
        ]);

        // Act
        $filtered = $collection->filterByMinDuration(Duration::fromMinutes(10));

        // Assert
        $this->assertSame([], $filtered->all());
    }

    public function testGroupingOnlyAggregatesEntriesMeetingMinimumDuration(): void
    {
        // Arrange
        $date = new DateTimeImmutable('2023-01-01');
        $collection = new TimeEntryCollection([
            new TimeEntry('T1', Duration::fromMinutes(5), 'Dev', $date),
            new TimeEntry('T1', Duration::fromMinutes(10), 'Dev', $date),
            new TimeEntry('T1', Duration::fromMilliseconds(900_001), 'Dev', $date),
        ]);

        // Act
        $grouped = $collection->filterByMinDuration(Duration::fromMinutes(10))->grouped()->all();

        // Assert
        $this->assertCount(1, $grouped);
        $this->assertSame(1_500_001, $grouped[0]->duration->toMilliseconds());
    }

    public function testGroupedAggregatesEntries(): void
    {
        // Arrange
        $date = new DateTimeImmutable('2023-01-01');
        $entries = [
            new TimeEntry('T1', Duration::fromMinutes(60), 'Dev', $date, 'Task 1 first part'),
            new TimeEntry('T1', Duration::fromMinutes(30), 'Dev', $date, 'Task 1 second part'),
            new TimeEntry('T2', Duration::fromMinutes(45), 'Meeting', $date, 'Meeting 1'),
            new TimeEntry('T1', Duration::fromMinutes(15), 'Review', $date, 'Reviewing T1'),
        ];

        $collection = new TimeEntryCollection($entries);

        // Act
        $result = $collection->grouped();
        $grouped = $result->all();

        // Assert
        $this->assertNotSame($collection, $result);
        $this->assertSame($entries, $collection->all());
        $this->assertCount(3, $grouped);

        // Check T1 Dev
        $this->assertEquals('T1', $grouped[0]->taskId);
        $this->assertEquals(Duration::fromMinutes(90), $grouped[0]->duration);
        $this->assertEquals('Dev', $grouped[0]->workType);
        $this->assertEquals("- Task 1 first part\n- Task 1 second part", $grouped[0]->comment);

        // Check T1 Review
        $this->assertEquals('T1', $grouped[1]->taskId);
        $this->assertEquals(Duration::fromMinutes(15), $grouped[1]->duration);
        $this->assertEquals('Review', $grouped[1]->workType);
        $this->assertEquals("- Reviewing T1", $grouped[1]->comment);

        // Check T2 Meeting
        $this->assertEquals('T2', $grouped[2]->taskId);
        $this->assertEquals(Duration::fromMinutes(45), $grouped[2]->duration);
        $this->assertEquals('Meeting', $grouped[2]->workType);
        $this->assertEquals("- Meeting 1", $grouped[2]->comment);
    }

    public function testGroupedSortsByDate(): void
    {
        // Arrange
        $date1 = new DateTimeImmutable('2023-01-02');
        $date2 = new DateTimeImmutable('2023-01-01');

        $entries = [
            new TimeEntry('T1', Duration::fromMinutes(60), 'Dev', $date1),
            new TimeEntry('T2', Duration::fromMinutes(30), 'Dev', $date2),
        ];

        $collection = new TimeEntryCollection($entries);

        // Act
        $grouped = $collection->grouped()->all();

        // Assert
        $this->assertCount(2, $grouped);
        $this->assertEquals('2023-01-01', $grouped[0]->date->format('Y-m-d'));
        $this->assertEquals('2023-01-02', $grouped[1]->date->format('Y-m-d'));
    }

    public function testCombinesDuplicateCommentsOnlyOnce(): void
    {
        // Arrange
        $date = new DateTimeImmutable('2023-01-01');
        $entries = [
            new TimeEntry('T1', Duration::fromMinutes(30), 'Dev', $date, 'Work'),
            new TimeEntry('T1', Duration::fromMinutes(30), 'Dev', $date, 'Work'),
        ];

        $collection = new TimeEntryCollection($entries);

        // Act
        $grouped = $collection->grouped()->all();

        // Assert
        $this->assertCount(1, $grouped);
        $this->assertEquals("- Work", $grouped[0]->comment);
    }

    public function testConstructorAcceptsGenerator(): void
    {
        // Arrange
        $date = new DateTimeImmutable('2023-01-01');
        $generator = (function () use ($date): \Generator {
            yield new TimeEntry('T1', Duration::fromMinutes(60), 'Dev', $date);
            yield new TimeEntry('T2', Duration::fromMinutes(30), 'Meeting', $date);
        })();

        // Act
        $collection = new TimeEntryCollection($generator);

        // Assert
        $this->assertCount(2, $collection->all());
        $this->assertSame('T1', $collection->all()[0]->taskId);
        $this->assertSame('T2', $collection->all()[1]->taskId);
    }

    public function testGroupedTrimsWhitespaceFromComments(): void
    {
        // Arrange
        $date = new DateTimeImmutable('2023-01-01');
        $entries = [
            new TimeEntry('T1', Duration::fromMinutes(30), 'Dev', $date, '  spaced comment  '),
        ];

        $collection = new TimeEntryCollection($entries);

        // Act
        $grouped = $collection->grouped()->all();

        // Assert
        $this->assertCount(1, $grouped);
        $this->assertSame('- spaced comment', $grouped[0]->comment);
    }
}
