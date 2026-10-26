<?php
/**
 * Automatically deletes jobs whose openings have reached 0 (or below)
 * or whose application deadline (due_date) has passed.
 *
 * Deletes referencing rows in `application` first within a transaction
 * to satisfy foreign key constraints.
 *
 * @param mysqli $conn Active MySQLi database connection.
 * @return int Number of job postings deleted.
 */
function cleanupExpiredAndFilledJobs($conn)
{
    if (!$conn) {
        return 0;
    }

    $today = date('Y-m-d');
    $deletedCount = 0;

    mysqli_begin_transaction($conn);

    try {
        // 1. Remove applications linked to expired or filled jobs
        $delAppsSql = "
            DELETE a
            FROM application a
            INNER JOIN job j ON a.job_id = j.job_id
            WHERE j.no_of_opening <= 0
               OR j.due_date < ?
        ";
        $appStmt = mysqli_prepare($conn, $delAppsSql);
        if (!$appStmt) {
            throw new RuntimeException('Failed to prepare application cleanup query: ' . mysqli_error($conn));
        }
        mysqli_stmt_bind_param($appStmt, "s", $today);
        if (!mysqli_stmt_execute($appStmt)) {
            $err = mysqli_stmt_error($appStmt);
            mysqli_stmt_close($appStmt);
            throw new RuntimeException('Failed to execute application cleanup query: ' . $err);
        }
        mysqli_stmt_close($appStmt);

        // 2. Delete the expired or filled job postings
        $delJobsSql = "
            DELETE FROM job
            WHERE no_of_opening <= 0
               OR due_date < ?
        ";
        $jobStmt = mysqli_prepare($conn, $delJobsSql);
        if (!$jobStmt) {
            throw new RuntimeException('Failed to prepare job cleanup query: ' . mysqli_error($conn));
        }
        mysqli_stmt_bind_param($jobStmt, "s", $today);
        if (!mysqli_stmt_execute($jobStmt)) {
            $err = mysqli_stmt_error($jobStmt);
            mysqli_stmt_close($jobStmt);
            throw new RuntimeException('Failed to execute job cleanup query: ' . $err);
        }
        $deletedCount = mysqli_stmt_affected_rows($jobStmt);
        mysqli_stmt_close($jobStmt);

        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        error_log("Job auto-cleanup failed: " . $e->getMessage());
        return 0;
    }

    return $deletedCount;
}
