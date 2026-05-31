<?php
// ── includes/grading.php ─────────────────────────────────────

function normalizeAnswerIds(string $answer): array {
    $ids = array_filter(array_map('trim', explode(',', $answer)), static fn($v) => $v !== '');
    $ids = array_values(array_unique(array_map('strval', $ids)));
    sort($ids, SORT_NATURAL);
    return $ids;
}

function gradeQuestionAnswer(PDO $pdo, int $questionId, string $answer): array {
    $stmt = $pdo->prepare('SELECT id, type, marks FROM questions WHERE id=?');
    $stmt->execute([$questionId]);
    $question = $stmt->fetch();
    if (!$question) {
        return ['is_correct' => 0, 'awarded_marks' => 0.0];
    }

    $marks = (float)$question['marks'];
    $awarded = 0.0;
    $isCorrect = 0;

    if ($question['type'] === 'numerical') {
        $correct = $pdo->prepare('SELECT option_text FROM options WHERE question_id=? AND is_correct=1 LIMIT 1');
        $correct->execute([$questionId]);
        $correctVal = trim((string)$correct->fetchColumn());
        $givenVal = trim($answer);

        if ($correctVal !== '' && $givenVal !== '' && is_numeric($correctVal) && is_numeric($givenVal)) {
            $isCorrect = abs((float)$givenVal - (float)$correctVal) <= 0.0001 ? 1 : 0;
        } else {
            $isCorrect = strcasecmp($givenVal, $correctVal) === 0 ? 1 : 0;
        }
        $awarded = $isCorrect ? $marks : 0.0;
    } elseif ($question['type'] === 'mcq_single') {
        $correct = $pdo->prepare('SELECT id FROM options WHERE question_id=? AND is_correct=1 LIMIT 1');
        $correct->execute([$questionId]);
        $correctId = (string)$correct->fetchColumn();
        $given = normalizeAnswerIds($answer);

        $isCorrect = count($given) === 1 && $given[0] === $correctId ? 1 : 0;
        $awarded = $isCorrect ? $marks : 0.0;
    } else {
        $correctIds = $pdo->prepare('SELECT id FROM options WHERE question_id=? AND is_correct=1 ORDER BY id');
        $correctIds->execute([$questionId]);
        $correctIds = array_map('strval', array_column($correctIds->fetchAll(), 'id'));
        sort($correctIds, SORT_NATURAL);

        $givenIds = normalizeAnswerIds($answer);
        $wrongIds = array_diff($givenIds, $correctIds);
        $correctGiven = array_intersect($givenIds, $correctIds);

        if ($correctIds && !$wrongIds && $correctGiven) {
            $awarded = round($marks * (count($correctGiven) / count($correctIds)), 2);
        }
        $isCorrect = ($correctIds && !$wrongIds && count($correctGiven) === count($correctIds)) ? 1 : 0;
    }

    return [
        'is_correct' => $isCorrect,
        'awarded_marks' => round($awarded, 2),
    ];
}
