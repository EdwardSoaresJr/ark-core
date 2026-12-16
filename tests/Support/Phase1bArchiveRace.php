<?php

namespace Tests\Support;

/**
 * Evaluate an archive/assignment race from committed state and commit order.
 *
 * A successful assignment that committed before archive may remain. A new
 * assignment that committed after archive is forbidden. Observed values are
 * never rewritten to satisfy an assertion.
 */
final class Phase1bArchiveRace
{
    /**
     * @param  array{
     *     assign_status: int,
     *     archive_status: int,
     *     assign_committed_at: float|null,
     *     archive_committed_at: float|null,
     *     job_category_id: int|null,
     *     archived_category_id: int,
     *     category_archived: bool,
     *     previous_category_id: int|null
     * }  $race
     * @return array{order: string, forbidden: bool, preserved_existing: bool, rejected_new_assignment: bool}
     */
    public static function evaluate(array $race): array
    {
        $assignCommitted = $race['assign_committed_at'];
        $archiveCommitted = $race['archive_committed_at'];
        $order = 'unknown';

        if (is_float($assignCommitted) && is_float($archiveCommitted)) {
            if ($assignCommitted < $archiveCommitted) {
                $order = 'assignment_before_archive';
            } elseif ($archiveCommitted < $assignCommitted) {
                $order = 'archive_before_assignment';
            } else {
                $order = 'same_timestamp';
            }
        }

        $assignedToArchived = $race['category_archived']
            && $race['job_category_id'] !== null
            && (int) $race['job_category_id'] === (int) $race['archived_category_id'];

        $forbidden = $assignedToArchived
            && (int) $race['assign_status'] === 302
            && $order !== 'assignment_before_archive'
            && $race['previous_category_id'] !== (int) $race['archived_category_id'];

        $preservedExisting = $assignedToArchived
            && (int) $race['assign_status'] === 302
            && $order === 'assignment_before_archive';

        $rejectedNewAssignment = $race['category_archived']
            && (int) $race['assign_status'] !== 302
            && (
                $race['job_category_id'] === null
                || (int) $race['job_category_id'] === (int) ($race['previous_category_id'] ?? 0)
            );

        return [
            'order' => $order,
            'forbidden' => $forbidden,
            'preserved_existing' => $preservedExisting,
            'rejected_new_assignment' => $rejectedNewAssignment,
        ];
    }
}
