<?php
/**
 * UniAssist - rule matcher.
 *
 * Pure PHP, no database access: it scores a student's message against
 * the keyword lists stored in chatbot_rules and returns the best rule.
 *
 * Scoring per keyword / phrase (highest keyword score of a rule is used):
 *   100 + words   exact phrase match (the whole message equals the phrase)
 *    20 + 10*words phrase found inside the message (whole words, in order)
 *    15 + 3*words  all important words of a multi-word phrase are present (any order)
 *    12            partial match of a single keyword (prefix, e.g. "registering")
 *    11            near match of a single keyword (one typo, e.g. "registraton")
 * Very short single keywords (4 characters or fewer, e.g. "hi", "help", "menu")
 * only match when they are the whole message, so they do not fire by accident.
 *
 * Final rule score = keyword score + rule priority.
 * Conversation context: when several rules score almost the same (within 9 points)
 * the rule that belongs to the category of the previous answer wins.
 */
class RuleMatcher
{
    const CONTEXT_TOLERANCE = 9;

    private static $stopwords = array(
        'a', 'an', 'the', 'i', 'my', 'me', 'do', 'does', 'did', 'can', 'could', 'how', 'what', 'is', 'are', 'am',
        'to', 'of', 'for', 'in', 'on', 'and', 'or', 'when', 'where', 'will', 'should', 'would', 'about', 'please',
        'you', 'your', 'it', 'be', 'get', 'we', 'with', 'at', 'by', 'from', 'that', 'this', 'there', 'if',
    );

    /** Split a stored keyword string into a list of normalised phrases. */
    public static function splitKeywords($raw)
    {
        $parts = preg_split('/[,\n\r]+/', (string) $raw);
        $result = array();
        if ($parts === false) {
            return $result;
        }
        foreach ($parts as $part) {
            $norm = normalize_text($part);
            if ($norm !== '' && !in_array($norm, $result, true)) {
                $result[] = $norm;
            }
        }
        return $result;
    }

    /** Score one normalised keyword against a normalised message (0 = no match). */
    public static function scoreKeyword($kw, $msg, array $msgTokens)
    {
        if ($kw === '' || $msg === '') {
            return 0;
        }

        $kwTokens = explode(' ', $kw);
        $n = count($kwTokens);

        if ($msg === $kw) {
            return 100 + $n;
        }

        // Short single words only match when they are the entire message.
        if ($n === 1 && mb_strlen($kw, 'UTF-8') <= 4) {
            return 0;
        }

        // Whole-word phrase found inside the message.
        if (strpos(' ' . $msg . ' ', ' ' . $kw . ' ') !== false) {
            return 20 + 10 * $n;
        }

        if ($n === 1) {
            $len = mb_strlen($kw, 'UTF-8');
            $best = 0;
            foreach ($msgTokens as $token) {
                $tlen = mb_strlen($token, 'UTF-8');
                if ($len >= 5 && $tlen > $len && $tlen - $len <= 4 && mb_strpos($token, $kw, 0, 'UTF-8') === 0) {
                    $best = max($best, 12);
                } elseif ($len >= 6 && abs($tlen - $len) <= 1 && $tlen >= 6 && levenshtein($token, $kw) <= 1) {
                    $best = max($best, 11);
                }
            }
            return $best;
        }

        // Multi-word phrase: all important words present, in any order.
        $content = array();
        foreach ($kwTokens as $w) {
            if (!in_array($w, self::$stopwords, true)) {
                $content[] = $w;
            }
        }
        if (count($content) >= 2) {
            foreach ($content as $w) {
                if (!in_array($w, $msgTokens, true)) {
                    return 0;
                }
            }
            return 15 + 3 * count($content);
        }

        return 0;
    }

    /**
     * Find the best rule.
     *
     * @param array    $rules           rows with id, category_id, keyword, priority (is_active already filtered)
     * @param string   $message         raw or normalised message
     * @param int|null $contextCategory category id of the previous answer, if any
     * @return array|null               the winning rule row plus 'score', or null
     */
    public static function best(array $rules, $message, $contextCategory = null)
    {
        $msg = normalize_text($message);
        if ($msg === '') {
            return null;
        }
        $msgTokens = explode(' ', $msg);

        $scored = array();
        foreach ($rules as $rule) {
            $top = 0;
            foreach (self::splitKeywords($rule['keyword']) as $kw) {
                $s = self::scoreKeyword($kw, $msg, $msgTokens);
                if ($s > $top) {
                    $top = $s;
                }
            }
            if ($top > 0) {
                $rule['score'] = $top + (int) $rule['priority'];
                $scored[] = $rule;
            }
        }

        if (empty($scored)) {
            return null;
        }

        usort($scored, array('RuleMatcher', 'compareRules'));
        $best = $scored[0];

        if ($contextCategory !== null) {
            foreach ($scored as $rule) {
                if ($rule['score'] < $best['score'] - self::CONTEXT_TOLERANCE) {
                    break; // list is sorted, nothing closer remains
                }
                if ((int) $rule['category_id'] === (int) $contextCategory) {
                    return $rule; // first = highest scoring rule of the context category
                }
            }
        }

        return $best;
    }

    /** Sort: higher score first, then higher priority, then lower id. */
    public static function compareRules($a, $b)
    {
        if ($a['score'] !== $b['score']) {
            return $a['score'] > $b['score'] ? -1 : 1;
        }
        if ((int) $a['priority'] !== (int) $b['priority']) {
            return (int) $a['priority'] > (int) $b['priority'] ? -1 : 1;
        }
        return (int) $a['id'] - (int) $b['id'];
    }
}
