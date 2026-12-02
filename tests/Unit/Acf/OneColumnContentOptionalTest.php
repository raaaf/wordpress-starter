<?php

declare(strict_types=1);

namespace Tests\Unit\Acf;

use Tests\Support\TestCase;
use WordpressStarter\Acf\FlexibleContent;

/**
 * "Eine Spalte" is also used as a bare section heading (badge plus H2) above
 * the following layout. A required
 * text field blocked saving that page in wp-admin ("Inhalt Wert ist
 * erforderlich"), reported by the owner on 2026-12-02.
 */
final class OneColumnContentOptionalTest extends TestCase
{
    public function testOneColumnContentIsOptional(): void
    {
        $content = null;

        foreach (FlexibleContent::layouts() as $layout) {
            if (( $layout['name'] ?? '' ) !== 'one_column') {
                continue;
            }
            foreach ($layout['sub_fields'] ?? [] as $field) {
                if (( $field['name'] ?? '' ) === 'content') {
                    $content = $field;
                }
            }
        }

        $this->assertNotNull($content, 'one_column has no content field');
        $this->assertEmpty($content['required'] ?? 0);
    }
}
