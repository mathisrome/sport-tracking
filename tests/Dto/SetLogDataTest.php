<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\SetDropData;
use App\Dto\SetLogData;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * §7 "Série réalisée": reps 0–200, a load ≥ 0 with a decimal comma or a free label, an RPE 1–10 by
 * steps of 0.5, optional unless required; the time of a timed set, always optional.
 */
final class SetLogDataTest extends KernelTestCase
{
    public function testAValidWorkSetWithADecimalComma(): void
    {
        $data = $this->data(SetType::Work, 8, '82,5', '8,5');

        self::assertSame([], $this->violations($data));
        self::assertSame('82.5', $data->toLoad(WeightUnit::Kg)?->value);
        self::assertNull($data->loadLabel());
        self::assertSame('8.5', $data->rpeValue());
    }

    public function testAFreeLabelReplacesTheLoad(): void
    {
        $data = $this->data(SetType::Work, 12, 'PDC', '7');

        self::assertSame([], $this->violations($data));
        self::assertNull($data->toLoad(WeightUnit::Kg));
        self::assertSame('PDC', $data->loadLabel());
    }

    public function testTheLoadIsRequiredOnEverySet(): void
    {
        self::assertSame(['load'], $this->violations($this->data(SetType::Work, 10, null, '8')));
        self::assertSame(['load'], $this->violations($this->data(SetType::Work, 10, '   ', '8')));
        self::assertSame(['load'], $this->violations($this->data(SetType::Warmup, 10, null, null)));
    }

    public function testTheRpeIsOptionalOnEverySet(): void
    {
        self::assertSame([], $this->violations($this->data(SetType::Warmup, 10, '40', null)));
        self::assertSame([], $this->violations($this->data(SetType::Work, 10, '40', null)));
    }

    public function testEachDropIsCheckedLikeItsSet(): void
    {
        $data = $this->data(SetType::Work, 14, '40', '10');
        $data->drops = [$this->drop(5, '32,5'), $this->drop(8, 'PDC')];
        self::assertSame([], $this->violations($data));

        $data->drops = [$this->drop(null, '30'), $this->drop(5, '-5'), $this->drop(5, null)];
        self::assertSame(['drops[0].reps', 'drops[1].load', 'drops[2].load'], $this->violations($data));

        $data->drops = [$this->drop(null, ' '), $this->drop(5, '30', '10,5'), $this->drop(null, null, '9')];
        self::assertSame(['drops[1].rpe', 'drops[2].reps', 'drops[2].load'], $this->violations($data), 'A row left empty is no drop.');
        self::assertCount(2, $data->filledDrops());

        $data->drops = array_fill(0, SetLogData::MAX_DROPS + 1, $this->drop(5, '30'));
        self::assertSame(['drops'], $this->violations($data));
    }

    public function testInvalidValuesAreReported(): void
    {
        self::assertSame(['reps'], $this->violations($this->data(SetType::Work, null, '40', '8')));
        self::assertSame(['reps'], $this->violations($this->data(SetType::Work, 201, '40', '8')));
        self::assertSame(['load'], $this->violations($this->data(SetType::Work, 8, '-5', '8')), 'A negative load is no label.');
        self::assertSame(['load'], $this->violations($this->data(SetType::Work, 8, '82,5,5', '8')));
        self::assertSame(['rpe'], $this->violations($this->data(SetType::Work, 8, '40', '8,3')));
        self::assertSame(['rpe'], $this->violations($this->data(SetType::Work, 8, '40', '10,5')));
        self::assertSame(['rpe'], $this->violations($this->data(SetType::Work, 8, '40', '0')));
    }

    public function testTheTimeIsTypedInMinutesAndSeconds(): void
    {
        foreach ([[4, 40, 280], [5, null, 300], [null, 45, 45], [null, null, null]] as [$minutes, $seconds, $expected]) {
            $data = $this->data(SetType::Work, 100, 'PDC', null);
            [$data->minutes, $data->seconds] = [$minutes, $seconds];

            self::assertSame([], $this->violations($data));
            self::assertSame($expected, $data->durationSeconds());
        }
        foreach ([[4, 60], [0, 0], [null, 0]] as [$minutes, $seconds]) {
            $data = $this->data(SetType::Work, 100, 'PDC', null);
            [$data->minutes, $data->seconds] = [$minutes, $seconds];

            self::assertSame(['seconds'], $this->violations($data));
        }
    }

    public function testARequiredRpeIsAskedForOnAWorkSetOnly(): void
    {
        self::assertSame(['rpe'], $this->violations($this->data(SetType::Work, 8, '40', null, true)));
        self::assertSame([], $this->violations($this->data(SetType::Work, 8, '40', '8', true)));
        self::assertSame([], $this->violations($this->data(SetType::Warmup, 8, '40', null, true)));
    }

    private function data(SetType $type, ?int $reps, ?string $load, ?string $rpe, bool $rpeRequired = false): SetLogData
    {
        $data = new SetLogData($type, $rpeRequired);
        $data->reps = $reps;
        $data->load = $load;
        $data->rpe = $rpe;

        return $data;
    }

    /**
     * @return list<string> paths of the violations
     */
    private function violations(SetLogData $data): array
    {
        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($data);

        return array_values(array_map(static fn (ConstraintViolationInterface $v): string => $v->getPropertyPath(), iterator_to_array($violations)));
    }

    private function drop(?int $reps, ?string $load, ?string $rpe = null): SetDropData
    {
        $drop = new SetDropData();
        $drop->reps = $reps;
        $drop->load = $load;
        $drop->rpe = $rpe;

        return $drop;
    }
}
