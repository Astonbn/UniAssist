<?php
namespace UniAssist\Modules;

/** Small form helpers for custom pages (all output escaped). */
class Ui
{
    private static function wrap($name, $label, $inner, array $o)
    {
        $err = isset($o['error']) && $o['error'] !== '' ? '<small class="field-error">' . e($o['error']) . '</small>' : '';
        $help = isset($o['help']) ? '<small class="help">' . e($o['help']) . '</small>' : '';
        return '<div class="field' . (!empty($o['wide']) ? ' wide' : '') . (isset($o['error']) && $o['error'] !== '' ? ' has-error' : '') . '"><label for="' . e($name) . '">' . e($label) . (!empty($o['required']) ? ' <span class="req">*</span>' : '') . '</label>' . $inner . $help . $err . '</div>';
    }

    public static function input($name, $label, $value, $type = 'text', array $o = array())
    {
        $max = isset($o['max']) ? ' maxlength="' . (int) $o['max'] . '"' : '';
        $req = !empty($o['required']) ? ' required' : '';
        $ac = isset($o['autocomplete']) ? ' autocomplete="' . e($o['autocomplete']) . '"' : '';
        $extra = isset($o['attrs']) ? ' ' . $o['attrs'] : '';
        echo self::wrap($name, $label, '<input type="' . e($type) . '" id="' . e($name) . '" name="' . e($name) . '" value="' . e($value) . '"' . $max . $req . $ac . $extra . '>', $o);
    }

    public static function textarea($name, $label, $value, array $o = array())
    {
        $o['wide'] = true;
        echo self::wrap($name, $label, '<textarea id="' . e($name) . '" name="' . e($name) . '" rows="' . (int) (isset($o['rows']) ? $o['rows'] : 4) . '" maxlength="' . (int) (isset($o['max']) ? $o['max'] : 2000) . '"' . (!empty($o['required']) ? ' required' : '') . '>' . e($value) . '</textarea>', $o);
    }

    public static function select($name, $label, array $options, $value, array $o = array())
    {
        $h = '<select id="' . e($name) . '" name="' . e($name) . '"' . (!empty($o['required']) ? ' required' : '') . '>';
        if (isset($o['blank'])) {
            $h .= '<option value="">' . e($o['blank']) . '</option>';
        }
        foreach ($options as $k => $v) {
            $h .= '<option value="' . e($k) . '"' . ((string) $k === (string) $value ? ' selected' : '') . '>' . e($v) . '</option>';
        }
        echo self::wrap($name, $label, $h . '</select>', $o);
    }

    public static function alert($type, $msg)
    {
        $icons = array('success' => 'fa-circle-check', 'error' => 'fa-circle-exclamation', 'warning' => 'fa-triangle-exclamation', 'info' => 'fa-circle-info');
        return '<div class="ums-alert ums-alert-' . e($type) . '" role="alert"><i class="fa-solid ' . $icons[$type] . '" aria-hidden="true"></i><div>' . $msg . '</div></div>';
    }

    public static function date($v)
    {
        return $v ? date('j M Y', strtotime($v)) : '-';
    }

    public static function datetime($v)
    {
        return $v ? date('j M Y, H:i', strtotime($v)) : '-';
    }

    /** current page number from ?page= */
    public static function page()
    {
        return isset($_GET['page']) && ctype_digit((string) $_GET['page']) ? max(1, (int) $_GET['page']) : 1;
    }

    /** Pager keeping the other query parameters. */
    public static function pager($self, array $query, $page, $pages, $total)
    {
        unset($query['page']);
        $qs = http_build_query(array_filter($query, function ($v) { return $v !== '' && $v !== 0 && $v !== null; }));
        $base = $self . '?' . ($qs !== '' ? $qs . '&' : '');
        echo '<div class="pager"><span class="muted">' . (int) $total . ' record' . ($total === 1 ? '' : 's') . '</span>';
        if ($pages > 1) {
            echo '<nav aria-label="Pages">';
            if ($page > 1) { echo '<a class="btn btn-light btn-sm" href="' . e(url($base . 'page=' . ($page - 1))) . '">&laquo; Previous</a>'; }
            echo '<span class="pager-now">Page ' . (int) $page . ' of ' . (int) $pages . '</span>';
            if ($page < $pages) { echo '<a class="btn btn-light btn-sm" href="' . e(url($base . 'page=' . ($page + 1))) . '">Next &raquo;</a>'; }
            echo '</nav>';
        }
        echo '</div>';
    }
}
