<?php
/**
 * Adds a FAQPage piece to the Yoast schema graph for posts that store their FAQ in `_bl_faq`
 * (JSON list of {q, a}).
 */

add_filter('wpseo_schema_graph', function ($graph, $context) {
    if (!is_singular('post')) {
        return $graph;
    }

    $faq = json_decode((string) get_post_meta(get_the_ID(), '_bl_faq', true), true);
    if (empty($faq)) {
        return $graph;
    }

    $graph[] = [
        '@type'      => 'FAQPage',
        '@id'        => $context->canonical . '#faq',
        'url'        => $context->canonical,
        'isPartOf'   => ['@id' => $context->canonical],
        'mainEntity' => array_map(fn($item) => [
            '@type'          => 'Question',
            'name'           => $item['q'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
        ], $faq),
    ];

    return $graph;
}, 10, 2);
