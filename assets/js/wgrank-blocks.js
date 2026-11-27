/**
 * WGRank Gutenberg Blocks
 * 1. wgrank/language-switcher - Dynamic language switcher block
 * 2. wgrank/notranslate - Block container to exempt content from AI translation
 */
(function(wp) {
    'use strict';

    if (!wp || !wp.blocks || !wp.element) {
        return;
    }

    var registerBlockType = wp.blocks.registerBlockType;
    var el = wp.element.createElement;
    var Fragment = wp.element.Fragment;
    var __ = wp.i18n.__;
    var InspectorControls = wp.blockEditor ? wp.blockEditor.InspectorControls : wp.editor.InspectorControls;
    var useBlockProps = wp.blockEditor ? wp.blockEditor.useBlockProps : null;
    var InnerBlocks = wp.blockEditor ? wp.blockEditor.InnerBlocks : wp.editor.InnerBlocks;
    var PanelBody = wp.components.PanelBody;
    var SelectControl = wp.components.SelectControl;
    var Placeholder = wp.components.Placeholder;
    var ServerSideRender = wp.serverSideRender || (wp.components ? wp.components.ServerSideRender : null);

    // ==========================================
    // 1. LANGUAGE SWITCHER BLOCK
    // ==========================================
    registerBlockType('wgrank/language-switcher', {
        title: __('Language Switcher', 'wgrank-multilingual'),
        description: __('Display the WGRank multilingual language switcher dropdown.', 'wgrank-multilingual'),
        category: 'wgrank',
        icon: 'translation',
        keywords: [
            __('language', 'wgrank-multilingual'),
            __('switcher', 'wgrank-multilingual'),
            __('translate', 'wgrank-multilingual'),
            __('multilingual', 'wgrank-multilingual'),
            __('wgrank', 'wgrank-multilingual')
        ],
        supports: {
            align: ['left', 'center', 'right'],
            customClassName: true,
            spacing: {
                margin: true,
                padding: true
            }
        },
        attributes: {
            style: {
                type: 'string',
                default: 'default'
            },
            align: {
                type: 'string',
                default: ''
            }
        },
        edit: function(props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;
            var settingsUrl = (window.wgrankBlockData && window.wgrankBlockData.settingsUrl) ? window.wgrankBlockData.settingsUrl : 'admin.php?page=wgrank-settings';

            var blockProps = useBlockProps ? useBlockProps({
                className: 'wgrank-block-language-switcher-editor' + (attributes.align ? ' align' + attributes.align : '')
            }) : {
                className: 'wgrank-block-language-switcher-editor' + (attributes.align ? ' align' + attributes.align : '')
            };

            return el(Fragment, null,
                el(InspectorControls, null,
                    el(PanelBody, { title: __('Switcher Settings', 'wgrank-multilingual'), initialOpen: true },
                        el(SelectControl, {
                            label: __('Display Style', 'wgrank-multilingual'),
                            value: attributes.style,
                            options: [
                                { label: __('Default (From Global Settings)', 'wgrank-multilingual'), value: 'default' },
                                { label: __('Flag + Language Name', 'wgrank-multilingual'), value: 'flag_text' },
                                { label: __('Flag Only', 'wgrank-multilingual'), value: 'flag_only' },
                                { label: __('Language Name Only', 'wgrank-multilingual'), value: 'text_only' }
                            ],
                            onChange: function(newStyle) {
                                setAttributes({ style: newStyle });
                            },
                            help: __('Choose the visual appearance for this switcher block.', 'wgrank-multilingual')
                        }),
                        el('div', { style: { marginTop: '15px', paddingTop: '12px', borderTop: '1px solid #e2e4e7', fontSize: '12px', color: '#646970', lineHeight: '1.4' } },
                            __('To add or remove available languages, visit ', 'wgrank-multilingual'),
                            el('a', {
                                href: settingsUrl,
                                target: '_blank',
                                rel: 'noopener noreferrer',
                                style: { color: '#2271b1', textDecoration: 'underline' }
                            }, __('WGRank Settings', 'wgrank-multilingual')),
                            '.'
                        )
                    )
                ),
                el('div', blockProps,
                    ServerSideRender ? el(ServerSideRender, {
                        block: 'wgrank/language-switcher',
                        attributes: attributes
                    }) : el(Placeholder, {
                        icon: 'translation',
                        label: __('WGRank Language Switcher', 'wgrank-multilingual'),
                        instructions: __('Language switcher dropdown preview will be displayed here.', 'wgrank-multilingual')
                    })
                )
            );
        },
        save: function() {
            // Dynamic block rendered via PHP render_callback
            return null;
        }
    });

    // ==========================================
    // 2. DO NOT TRANSLATE BLOCK
    // ==========================================
    registerBlockType('wgrank/notranslate', {
        title: __('Do Not Translate', 'wgrank-multilingual'),
        description: __('Prevent any content or blocks inside this section from being translated by WGRank AI.', 'wgrank-multilingual'),
        category: 'wgrank',
        icon: 'shield',
        keywords: [
            __('notranslate', 'wgrank-multilingual'),
            __('exclude', 'wgrank-multilingual'),
            __('protect', 'wgrank-multilingual'),
            __('translate', 'wgrank-multilingual'),
            __('wgrank', 'wgrank-multilingual')
        ],
        supports: {
            html: false,
            customClassName: true
        },
        edit: function(props) {
            var blockProps = useBlockProps ? useBlockProps({
                className: 'wgrank-notranslate-block-editor'
            }) : {
                className: 'wgrank-notranslate-block-editor'
            };

            return el(Fragment, null,
                el(InspectorControls, null,
                    el(PanelBody, { title: __('Translation Protection', 'wgrank-multilingual'), initialOpen: true },
                        el('p', { style: { fontSize: '13px', lineHeight: '1.5', color: '#50575e', margin: '0' } },
                            __('Any blocks (text, headings, lists, code, etc.) placed inside this container are automatically exempted from translation. They will always appear in their original language on all translated pages.', 'wgrank-multilingual')
                        )
                    )
                ),
                el('div', blockProps,
                    el('div', { className: 'wgrank-notranslate-badge' },
                        el('span', { className: 'dashicons dashicons-shield', style: { marginRight: '6px', fontSize: '15px' } }),
                        __('Do Not Translate (WGRank AI Protected)', 'wgrank-multilingual')
                    ),
                    el(InnerBlocks, {
                        template: [['core/paragraph', { placeholder: __('Add content here that should NOT be translated...', 'wgrank-multilingual') }]],
                        templateLock: false
                    })
                )
            );
        },
        save: function(props) {
            var blockProps = useBlockProps ? useBlockProps.save({
                className: 'notranslate',
                translate: 'no'
            }) : {
                className: 'notranslate',
                translate: 'no'
            };

            return el('div', blockProps, el(InnerBlocks.Content));
        }
    });

})(window.wp);
