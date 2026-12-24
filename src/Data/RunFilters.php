<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\RunStatus;
use Illuminate\Http\Request;

/**
 * Validated filter and pagination parameters for the runs index.
 */
final readonly class RunFilters
{
    /** @var list<int> */
    public const array PER_PAGE_OPTIONS = [25, 50, 100];

    public function __construct(
        public ?int $pipelineId = null,
        public ?RunStatus $status = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?string $search = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $rawPipeline = $request->query('pipeline');
        $pipelineId = is_numeric($rawPipeline) && (int) $rawPipeline > 0 ? (int) $rawPipeline : null;

        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) ? RunStatus::tryFrom($rawStatus) : null;

        return new self(
            pipelineId: $pipelineId,
            status: $status,
            from: self::trimmedQuery($request, 'from'),
            to: self::trimmedQuery($request, 'to'),
            search: self::trimmedQuery($request, 'search'),
        );
    }

    public static function perPageFromRequest(Request $request): int
    {
        $requested = $request->integer('per_page', 25);

        return in_array($requested, self::PER_PAGE_OPTIONS, strict: true) ? $requested : 25;
    }

    public function hasAny(): bool
    {
        return (
            $this->pipelineId !== null
            || $this->status !== null
            || $this->from !== null
            || $this->to !== null
            || $this->search !== null
        );
    }

    public function hasBarFilters(): bool
    {
        return $this->pipelineId !== null || $this->from !== null || $this->to !== null;
    }

    /** @return array{pipeline: ?int, status: ?string, from: ?string, to: ?string, search: ?string} */
    public function toViewArray(): array
    {
        return [
            'pipeline' => $this->pipelineId,
            'status' => $this->status?->value,
            'from' => $this->from,
            'to' => $this->to,
            'search' => $this->search,
        ];
    }

    private static function trimmedQuery(Request $request, string $key): ?string
    {
        $raw = $request->query($key);

        if (!is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        return $trimmed !== '' ? $trimmed : null;
    }
}
