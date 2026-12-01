<?php

namespace Tests\Feature;

use App\Services\DocumentNumberService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class DocumentNumberServiceTest extends TestCase
{
    use DatabaseMigrations;

    public function test_numbers_are_sequential_per_document_type_and_month(): void
    {
        $numbers = app(DocumentNumberService::class);
        DB::transaction(function () use ($numbers): void {
            $date = new \DateTimeImmutable('2026-12-01');
            $this->assertSame('IAR 2026-12-0001', $numbers->next('IAR', $date));
            $this->assertSame('IAR 2026-12-0002', $numbers->next('IAR', $date));
            $this->assertSame('RIS 2026-12-0001', $numbers->next('RIS', $date));
            $this->assertSame('IAR 2027-01-0001', $numbers->next('IAR', new \DateTimeImmutable('2027-01-01')));
        });
    }

    public function test_rolled_back_document_does_not_consume_a_number(): void
    {
        $numbers = app(DocumentNumberService::class);
        $date = new \DateTimeImmutable('2026-12-01');
        try {
            DB::transaction(function () use ($numbers, $date): void {
                $numbers->next('IAR', $date);
                throw new RuntimeException('Roll back');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Roll back', $exception->getMessage());
        }

        $this->assertSame('IAR 2026-12-0001', DB::transaction(fn () => $numbers->next('IAR', $date)));
    }

    public function test_number_generation_requires_an_open_transaction(): void
    {
        $this->expectException(LogicException::class);
        app(DocumentNumberService::class)->next('IAR', new \DateTimeImmutable('2026-12-01'));
    }
}
