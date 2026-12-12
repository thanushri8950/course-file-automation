<?php

final class AssessmentAttainmentCalculator
{
    private static function level($percent)
    {
        if ($percent < 50) return 0;
        if ($percent < 60) return 1;
        if ($percent < 70) return 2;
        return 3;
    }

    public static function calculate(array $data)
    {
        $marksByItem = array();
        foreach ($data['marks'] as $mark) $marksByItem[$mark['item_code']][] = $mark['marks'];
        $itemResults = array(); $coResults = array();
        foreach ($data['items'] as $code => $item) {
            $scores = isset($marksByItem[$code]) ? $marksByItem[$code] : array();
            $passed = 0;
            foreach ($scores as $score) if ($score >= $item['max'] * 0.60) $passed++;
            $percent = count($scores) ? ($passed / count($scores)) * 100 : null;
            $level = $percent === null ? null : self::level($percent);
            $itemResults[$code] = array('item_code' => $code, 'type' => $item['type'], 'category' => $item['category'], 'co' => $item['co'], 'max' => $item['max'], 'marks_count' => count($scores), 'reached_count' => $passed, 'percent_at_least_60' => $percent, 'attainment' => $level);
            if (!isset($coResults[$item['co']])) $coResults[$item['co']] = array('formative' => null, 'summative' => null, 'direct' => null, 'indirect' => null, 'survey_count' => 0, 'formative_coverage' => 0, 'summative_coverage' => 0);
        }
        $surveysByCo = array();
        foreach ($data['ratings'] as $rating) {
            $count = isset($rating['count']) ? max(0, (int)$rating['count']) : 1;
            $value = (int)$rating['rating'];
            if (!isset($surveysByCo[$rating['co']][$value])) $surveysByCo[$rating['co']][$value] = 0;
            $surveysByCo[$rating['co']][$value] += $count;
        }
        foreach (isset($data['survey_aggregates']) ? $data['survey_aggregates'] : array() as $rating) {
            $count = max(0, (int)$rating['count']);
            $value = (int)$rating['rating'];
            if (!isset($surveysByCo[$rating['co']][$value])) $surveysByCo[$rating['co']][$value] = 0;
            $surveysByCo[$rating['co']][$value] += $count;
        }
        foreach ($coResults as $co => &$result) {
            foreach (array('FORMATIVE' => 'formative', 'SUMMATIVE' => 'summative') as $type => $measure) {
                $weighted = 0; $weightTotal = 0;
                foreach ($itemResults as $item) {
                    if ($item['co'] === $co && $item['type'] === $type && $item['attainment'] !== null) {
                        $weighted += $item['attainment'] * $item['max']; $weightTotal += $item['max'];
                        $result[$measure . '_coverage'] += $item['marks_count'];
                    }
                }
                $result[$measure] = $weightTotal > 0 ? $weighted / $weightTotal : null;
            }
            if ($result['formative'] !== null && $result['summative'] !== null) $result['direct'] = 0.5 * $result['formative'] + 0.5 * $result['summative'];
            $ratingCounts = isset($surveysByCo[$co]) ? $surveysByCo[$co] : array();
            $totalRatings = array_sum($ratingCounts);
            $atLeastThree = 0; foreach ($ratingCounts as $rating => $count) if ((int)$rating >= 3) $atLeastThree += $count;
            $result['survey_count'] = $totalRatings;
            $result['indirect'] = $totalRatings ? self::level(($atLeastThree / $totalRatings) * 100) : null;
        }
        unset($result);

        $mapped = array();
        foreach ($data['mappings'] as $mapping) $mapped[$mapping['target']][] = $mapping;
        $programResults = array();
        foreach ($data['program_codes'] as $code => $kind) {
            $programResults[$code] = array('kind' => $kind, 'direct' => null, 'indirect' => null, 'mapped_cos' => 0, 'direct_coverage' => 0, 'indirect_coverage' => 0);
            $links = isset($mapped[$code]) ? $mapped[$code] : array();
            foreach (array('direct', 'indirect') as $measure) {
                $weighted = 0; $totalWeight = 0;
                foreach ($links as $link) {
                    $coValue = isset($coResults[$link['co']][$measure]) ? $coResults[$link['co']][$measure] : null;
                    if ($coValue === null) continue;
                    $weighted += $coValue * $link['weight']; $totalWeight += $link['weight'];
                    $programResults[$code][$measure . '_coverage']++;
                }
                if ($totalWeight > 0) $programResults[$code][$measure] = $weighted / $totalWeight;
            }
            $programResults[$code]['mapped_cos'] = count($links);
        }
        return array('items' => $itemResults, 'cos' => $coResults, 'program_outcomes' => $programResults);
    }
}
