<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marketco_DG_Styles
{
    private Marketco_DG_Settings $settings;

    public function __construct(Marketco_DG_Settings $settings)
    {
        $this->settings = $settings;
    }

    public function maybe_write(): void
    {
        if (!file_exists($this->path())) {
            $this->write();
        }
    }

    public function write($settings = null, $previous = null): bool
    {
        $directory = dirname($this->path());

        if (!wp_mkdir_p($directory)) {
            return false;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        WP_Filesystem();

        global $wp_filesystem;

        if ($wp_filesystem && $wp_filesystem->put_contents($this->path(), $this->css(), FS_CHMOD_FILE)) {
            return true;
        }

        return false !== file_put_contents($this->path(), $this->css(), LOCK_EX);
    }

    public function url(): string
    {
        $upload = wp_upload_dir();

        return trailingslashit($upload['baseurl']) . 'market-co-delivery-guard/marketco-banners.css';
    }

    public function version(): string
    {
        return MARKETCO_DG_VERSION . '.' . (int) $this->settings->get_setting('style_version', 1);
    }

    public function path(): string
    {
        $upload = wp_upload_dir();

        return trailingslashit($upload['basedir']) . 'market-co-delivery-guard/marketco-banners.css';
    }

    private function css(): string
    {
        $s = $this->settings->get();
        $font = $this->font_stack((string) $s['banner_font_family']);
        $shadow = !empty($s['banner_shadow']) ? '0 8px 28px rgba(0, 58, 37, 0.16)' : 'none';
        $width = (int) $s['banner_width'];
        $padding = (int) $s['banner_padding'];
        $radius = (int) $s['banner_border_radius'];
        $font_size = (int) $s['banner_font_size'];
        $heading_size = (int) $s['banner_heading_font_size'];
        $weight = (int) $s['banner_font_weight'];
        $line_height = (float) $s['banner_line_height'];
        $alignment = (string) $s['banner_alignment'];

        return ":root{"
            . "--marketco-banner-bg:{$s['banner_bg_color']};"
            . "--marketco-banner-text:{$s['banner_text_color']};"
            . "--marketco-banner-border:{$s['banner_border_color']};"
            . "--marketco-banner-accent:{$s['banner_accent_color']};"
            . "--marketco-banner-button-bg:{$s['banner_button_bg_color']};"
            . "--marketco-banner-button-text:{$s['banner_button_text_color']};"
            . "--marketco-banner-secondary-bg:{$s['banner_secondary_button_bg_color']};"
            . "--marketco-banner-secondary-text:{$s['banner_secondary_button_text_color']};"
            . "--marketco-banner-toast-bg:{$s['banner_toast_bg_color']};"
            . "--marketco-banner-toast-text:{$s['banner_toast_text_color']};"
            . "--marketco-banner-error:{$s['banner_error_color']};"
            . "--marketco-banner-font:{$font};"
            . "}"
            . ".marketco-geo-prompt,.marketco-blocked-notice,.marketco-modal-card{"
            . "background:{$s['banner_bg_color']};"
            . "border:1px solid {$s['banner_border_color']};"
            . "border-radius:{$radius}px;"
            . "box-shadow:{$shadow};"
            . "color:{$s['banner_text_color']};"
            . "font-family:{$font};"
            . "font-size:{$font_size}px;"
            . "font-weight:{$weight};"
            . "line-height:{$line_height};"
            . "max-width:calc(100vw - 40px);"
            . "padding:{$padding}px;"
            . "text-align:{$alignment};"
            . "width:{$width}px;"
            . "}"
            . ".marketco-geo-prompt h2,.marketco-modal-card h2{color:{$s['banner_accent_color']};font-size:{$heading_size}px;}"
            . ".marketco-blocked-message{color:{$s['banner_error_color']};}"
            . ".marketco-prompt-actions .button-primary,.marketco-gift-form .button-primary,.marketco-use-location{"
            . "background:{$s['banner_button_bg_color']};border-color:{$s['banner_button_bg_color']};color:{$s['banner_button_text_color']};"
            . "}"
            . ".marketco-prompt-actions .button:not(.button-primary),.marketco-gifting-link{"
            . "background:{$s['banner_secondary_button_bg_color']};border-color:{$s['banner_accent_color']};color:{$s['banner_secondary_button_text_color']};"
            . "}"
            . ".marketco-toast{background:{$s['banner_toast_bg_color']};border-radius:{$radius}px;color:{$s['banner_toast_text_color']};font-family:{$font};font-size:{$font_size}px;}"
            . ".marketco-placement-bottom-left{left:20px;right:auto;}"
            . ".marketco-placement-center{bottom:auto;left:50%;right:auto;top:50%;transform:translate(-50%,-50%);}"
            . "@media(min-width:720px){.marketco-geo-prompt.marketco-placement-bottom-left,.marketco-blocked-notice.marketco-placement-bottom-left{left:24px;right:auto;}}";
    }

    private function font_stack(string $key): string
    {
        $fonts = array(
            'system' => '-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif',
            'georgia' => 'Georgia,"Times New Roman",serif',
            'arial' => 'Arial,Helvetica,sans-serif',
            'verdana' => 'Verdana,Geneva,sans-serif',
            'trebuchet' => '"Trebuchet MS",Helvetica,sans-serif',
            'mono' => '"Courier New",Courier,monospace',
        );

        return $fonts[$key] ?? $fonts['system'];
    }
}
