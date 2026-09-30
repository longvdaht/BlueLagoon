<?php
if (! defined('ABSPATH')) {
    exit;
}

class XclearDocumentDownloadWidget extends \Elementor\Widget_Base
{
    private const COLOR_VALUE = 'color: {{VALUE}};';

    public function get_name()
    {
        return 'xclear_document_download_widget';
    }

    public function get_title()
    {
        return esc_html__('Xclear Document Download', 'xclear');
    }

    public function get_icon()
    {
        return 'eicon-download-button';
    }

    public function get_categories()
    {
        return ['xclear-widgets'];
    }

    public function get_script_depends()
    {
        return class_exists('DFlip') ? ['dflip-script'] : [];
    }

    public function get_style_depends()
    {
        $styles = ['xclear-document-download-widget-css'];
        if (class_exists('DFlip')) {
            $styles[] = 'dflip-style';
        }
        return $styles;
    }

    private function registerDocumentsSection(): void
    {
        $this->start_controls_section(
            'documents_section',
            [
                'label' => esc_html__('Documents', 'xclear'),
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );

        $repeater = new \Elementor\Repeater();

        $repeater->add_control(
            'doc_name',
            [
                'label' => esc_html__('File Name', 'xclear'),
                'type' => \Elementor\Controls_Manager::TEXT,
                'default' => esc_html__('File Name', 'xclear'),
                'label_block' => true,
            ]
        );

        $repeater->add_control(
            'doc_file',
            [
                'label' => esc_html__('File', 'xclear'),
                'type' => \Elementor\Controls_Manager::MEDIA,
                'media_type' => 'application',
                'description' => esc_html__('Upload file — URL and file size are detected automatically.', 'xclear'),
            ]
        );

        $this->add_control(
            'documents',
            [
                'label' => esc_html__('Document List', 'xclear'),
                'type' => \Elementor\Controls_Manager::REPEATER,
                'fields' => $repeater->get_controls(),
                'default' => [
                    [
                        'doc_name' => esc_html__('File Name', 'xclear'),
                    ],
                ],
                'title_field' => '{{{ doc_name }}}',
            ]
        );

        $this->end_controls_section();
    }

    private function registerButtonSection(): void
    {
        $this->start_controls_section(
            'button_section',
            [
                'label' => esc_html__('Button', 'xclear'),
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'button_text',
            [
                'label' => esc_html__('Button Label', 'xclear'),
                'type' => \Elementor\Controls_Manager::TEXT,
                'default' => esc_html__('Download', 'xclear'),
            ]
        );

        $this->end_controls_section();
    }

    private function registerIconsSection(): void
    {
        $this->start_controls_section(
            'icons_section',
            [
                'label' => esc_html__('Icons', 'xclear'),
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'file_icon',
            [
                'label' => esc_html__('File Icon', 'xclear'),
                'type' => \Elementor\Controls_Manager::MEDIA,
                'description' => esc_html__('Upload SVG icon for the document. Leave empty to use default.', 'xclear'),
            ]
        );

        $this->add_control(
            'button_icon',
            [
                'label' => esc_html__('Button Icon', 'xclear'),
                'type' => \Elementor\Controls_Manager::MEDIA,
                'description' => esc_html__('Upload SVG icon for the download button. Leave empty to use default.', 'xclear'),
                'separator' => 'before',
            ]
        );

        $this->end_controls_section();
    }

    private function registerStyleCardSection(): void
    {
        $this->start_controls_section(
            'style_card_section',
            [
                'label' => esc_html__('Card', 'xclear'),
                'tab' => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'card_bg_color',
            [
                'label' => esc_html__('Background Color', 'xclear'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .xclear-doc-download__item' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'icon_bg_color',
            [
                'label' => esc_html__('Icon Background Color', 'xclear'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'separator' => 'before',
                'selectors' => [
                    '{{WRAPPER}} .xclear-doc-download__icon' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'card_gap',
            [
                'label' => esc_html__('Gap Between Cards', 'xclear'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['px'],
                'range' => [
                    'px' => ['min' => 0, 'max' => 40],
                ],
                'selectors' => [
                    '{{WRAPPER}} .xclear-doc-download' => 'gap: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->end_controls_section();
    }

    private function registerStyleTextSection(): void
    {
        $this->start_controls_section(
            'style_text_section',
            [
                'label' => esc_html__('Text', 'xclear'),
                'tab' => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'style_name_heading',
            [
                'label' => esc_html__('File Name', 'xclear'),
                'type' => \Elementor\Controls_Manager::HEADING,
            ]
        );

        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), [
            'name'     => 'name_typography',
            'selector' => '{{WRAPPER}} .xclear-doc-download__name',
        ]);

        $this->add_control(
            'name_color',
            [
                'label' => esc_html__('Color', 'xclear'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .xclear-doc-download__name' => self::COLOR_VALUE,
                ],
            ]
        );

        $this->add_control(
            'style_size_heading',
            [
                'label' => esc_html__('File Size', 'xclear'),
                'type' => \Elementor\Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), [
            'name'     => 'size_typography',
            'selector' => '{{WRAPPER}} .xclear-doc-download__size',
        ]);

        $this->add_control(
            'size_color',
            [
                'label' => esc_html__('Color', 'xclear'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .xclear-doc-download__size' => self::COLOR_VALUE,
                ],
            ]
        );

        $this->end_controls_section();
    }

    private function registerStyleButtonSection(): void
    {
        $this->start_controls_section(
            'style_button_section',
            [
                'label' => esc_html__('Button', 'xclear'),
                'tab' => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'btn_bg_color',
            [
                'label' => esc_html__('Background Color', 'xclear'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .xclear-doc-download__btn' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), [
            'name'     => 'btn_typography',
            'selector' => '{{WRAPPER}} .xclear-doc-download__btn-text',
        ]);

        $this->add_control(
            'btn_text_color',
            [
                'label' => esc_html__('Text Color', 'xclear'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .xclear-doc-download__btn' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_section();
    }

    protected function register_controls()
    {
        $this->registerDocumentsSection();
        $this->registerButtonSection();
        $this->registerIconsSection();
        $this->registerStyleCardSection();
        $this->registerStyleTextSection();
        $this->registerStyleButtonSection();
    }

    private static function renderFileIcon(): void
    {
?>
        <svg width="17" height="20" viewBox="0 0 17 20" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path
                d="M16.2806 5.46938L11.0306 0.219375C10.9609 0.149749 10.8782 0.094539 10.7871 0.0568979C10.6961 0.0192569 10.5985 -7.72394e-05 10.5 2.31899e-07H1.5C1.10218 2.31899e-07 0.720644 0.158035 0.43934 0.43934C0.158035 0.720645 0 1.10218 0 1.5V18C0 18.3978 0.158035 18.7794 0.43934 19.0607C0.720644 19.342 1.10218 19.5 1.5 19.5H15C15.3978 19.5 15.7794 19.342 16.0607 19.0607C16.342 18.7794 16.5 18.3978 16.5 18V6C16.5001 5.90148 16.4807 5.80391 16.4431 5.71286C16.4055 5.62182 16.3503 5.53908 16.2806 5.46938ZM11.25 14.25H5.25C5.05109 14.25 4.86032 14.171 4.71967 14.0303C4.57902 13.8897 4.5 13.6989 4.5 13.5C4.5 13.3011 4.57902 13.1103 4.71967 12.9697C4.86032 12.829 5.05109 12.75 5.25 12.75H11.25C11.4489 12.75 11.6397 12.829 11.7803 12.9697C11.921 13.1103 12 13.3011 12 13.5C12 13.6989 11.921 13.8897 11.7803 14.0303C11.6397 14.171 11.4489 14.25 11.25 14.25ZM11.25 11.25H5.25C5.05109 11.25 4.86032 11.171 4.71967 11.0303C4.57902 10.8897 4.5 10.6989 4.5 10.5C4.5 10.3011 4.57902 10.1103 4.71967 9.96967C4.86032 9.82902 5.05109 9.75 5.25 9.75H11.25C11.4489 9.75 11.6397 9.82902 11.7803 9.96967C11.921 10.1103 12 10.3011 12 10.5C12 10.6989 11.921 10.8897 11.7803 11.0303C11.6397 11.171 11.4489 11.25 11.25 11.25ZM10.5 6V1.875L14.625 6H10.5Z"
                fill="#004073"
            />
        </svg>
    <?php
    }

    private static function renderDownloadIcon(): void
    {
    ?>
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="none">
            <path d="M15 8.5V12.5C15 12.7652 14.8946 13.0196 14.7071 13.2071C14.5196 13.3946 14.2652 13.5 14 13.5H2C1.73478 13.5 1.48043 13.3946 1.29289 13.2071C1.10536 13.0196 1 12.7652 1 12.5V8.5C1 8.23478 1.10536 7.98043 1.29289 7.79289C1.48043 7.60536 1.73478 7.5 2 7.5H4.5C4.63261 7.5 4.75979 7.55268 4.85355 7.64645C4.94732 7.74021 5 7.86739 5 8C5 8.13261 4.94732 8.25979 4.85355 8.35355C4.75979 8.44732 4.63261 8.5 4.5 8.5H2V12.5H14V8.5H11.5C11.3674 8.5 11.2402 8.44732 11.1464 8.35355C11.0527 8.25979 11 8.13261 11 8C11 7.86739 11.0527 7.74021 11.1464 7.64645C11.2402 7.55268 11.3674 7.5 11.5 7.5H14C14.2652 7.5 14.5196 7.60536 14.7071 7.79289C14.8946 7.98043 15 8.23478 15 8.5ZM7.64625 8.35375C7.69269 8.40024 7.74783 8.43712 7.80853 8.46228C7.86923 8.48744 7.93429 8.50039 8 8.50039C8.06571 8.50039 8.13077 8.48744 8.19147 8.46228C8.25217 8.43712 8.30731 8.40024 8.35375 8.35375L11.3538 5.35375C11.4476 5.25993 11.5003 5.13268 11.5003 5C11.5003 4.86732 11.4476 4.74007 11.3538 4.64625C11.2599 4.55243 11.1327 4.49972 11 4.49972C10.8673 4.49972 10.7401 4.55243 10.6462 4.64625L8.5 6.79313V1.5C8.5 1.36739 8.44732 1.24021 8.35355 1.14645C8.25979 1.05268 8.13261 1 8 1C7.86739 1 7.74021 1.05268 7.64645 1.14645C7.55268 1.24021 7.5 1.36739 7.5 1.5V6.79313L5.35375 4.64625C5.25993 4.55243 5.13268 4.49972 5 4.49972C4.86732 4.49972 4.74007 4.55243 4.64625 4.64625C4.55243 4.74007 4.49972 4.86732 4.49972 5C4.49972 5.13268 4.55243 5.25993 4.64625 5.35375L7.64625 8.35375ZM12.5 10.5C12.5 10.3517 12.456 10.2067 12.3736 10.0833C12.2912 9.95999 12.1741 9.86386 12.037 9.80709C11.9 9.75033 11.7492 9.73547 11.6037 9.76441C11.4582 9.79335 11.3246 9.86478 11.2197 9.96967C11.1148 10.0746 11.0434 10.2082 11.0144 10.3537C10.9855 10.4992 11.0003 10.65 11.0571 10.787C11.1139 10.9241 11.21 11.0412 11.3333 11.1236C11.4567 11.206 11.6017 11.25 11.75 11.25C11.9489 11.25 12.1397 11.171 12.2803 11.0303C12.421 10.8897 12.5 10.6989 12.5 10.5Z" fill="#004073"/>
        </svg>
    <?php
    }

    protected function render()
    {
        $settings = $this->get_settings_for_display();
        $button_text = $settings['button_text'] ?? esc_html__('Download', 'xclear');
        $file_icon_url = $settings['file_icon']['url'] ?? '';
        $button_icon_url = $settings['button_icon']['url'] ?? '';

        if (empty($settings['documents'])) {
            return;
        }

        $has_dflip = class_exists('DFlip');
        if ($has_dflip) {
            wp_enqueue_script('dflip-script');
            wp_enqueue_style('dflip-style');
        }
    ?>
        <div class="xclear-doc-download">
            <?php foreach ($settings['documents'] as $item) : ?>
                <?php
                $attachment_id = ! empty($item['doc_file']['id']) ? absint($item['doc_file']['id']) : 0;
                $url = ! empty($item['doc_file']['url']) ? $item['doc_file']['url'] : '#';
                $file_size = '';
                $is_pdf = false;

                if ($attachment_id) {
                    $file_path = get_attached_file($attachment_id);
                    if ($file_path && file_exists($file_path)) {
                        $file_size = size_format(filesize($file_path));
                    }
                    $mime = get_post_mime_type($attachment_id);
                    $is_pdf = ($mime === 'application/pdf');
                }

                if (! $is_pdf && ! empty($url) && $url !== '#') {
                    $url_path = wp_parse_url($url, PHP_URL_PATH);
                    if ($url_path) {
                        $ext = strtolower(pathinfo($url_path, PATHINFO_EXTENSION));
                        $is_pdf = ($ext === 'pdf');
                    }
                }

                $btn_classes = ['xclear-doc-download__btn'];
                $btn_attrs   = [
                    'href'   => esc_url($url),
                    'target' => '_blank',
                    'rel'    => 'noopener noreferrer',
                ];

                if ($has_dflip && $is_pdf) {
                    $btn_classes[] = '_df_custom';
                    $btn_classes[] = 'df-element';
                    $btn_attrs['data-df-lightbox'] = 'custom';
                    $btn_attrs['data-df-source']   = esc_url($url);
                    $btn_attrs['source']           = esc_url($url);
                }

                $attrs_html = '';
                foreach ($btn_attrs as $attr_key => $attr_val) {
                    $attrs_html .= ' ' . esc_attr($attr_key) . '="' . esc_attr($attr_val) . '"';
                }
                ?>
                <div class="xclear-doc-download__item">
                    <div class="xclear-doc-download__file">
                        <div class="xclear-doc-download__icon">
                            <?php if (! empty($file_icon_url)) : ?>
                                <img src="<?php echo esc_url($file_icon_url); ?>" alt="" class="xclear-doc-download__icon-img">
                            <?php else : ?>
                                <?php self::renderFileIcon(); ?>
                            <?php endif; ?>
                        </div>
                        <div class="xclear-doc-download__meta">
                            <?php if (! empty($item['doc_name'])) : ?>
                                <p class="xclear-doc-download__name"><?php echo esc_html($item['doc_name']); ?></p>
                            <?php endif; ?>
                            <?php if (! empty($file_size)) : ?>
                                <p class="xclear-doc-download__size"><?php echo esc_html($file_size); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <a class="<?php echo esc_attr(implode(' ', $btn_classes)); ?>"<?php echo $attrs_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                        <?php if (! empty($button_icon_url)) : ?>
                            <img src="<?php echo esc_url($button_icon_url); ?>" alt="" class="xclear-doc-download__btn-icon-img">
                        <?php else : ?>
                            <?php self::renderDownloadIcon(); ?>
                        <?php endif; ?>
                        <span class="xclear-doc-download__btn-text"><?php echo esc_html($button_text); ?></span>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
<?php
    }
}
