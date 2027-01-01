<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_home_references_versioned_icons_and_the_facility_webp_images(): void
    {
        $document = new DOMDocument;
        $document->loadHTML($this->get(route('home'))->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $page = new DOMXPath($document);

        foreach (['icon' => ['images/favicon-32.png', 32], 'apple-touch-icon' => ['images/apple-touch-icon.png', 180]] as $rel => [$file, $size]) {
            $links = $page->query('//head/link[@rel="'.$rel.'"]');
            $this->assertSame(1, $links->length);
            $this->assertFileExists(public_path($file));
            $this->assertSame($size.'x'.$size, $links->item(0)->getAttribute('sizes'));
            $this->assertSame(asset($file).'?v='.filemtime(public_path($file)), $links->item(0)->getAttribute('href'));
            $this->assertSame([$size, $size, IMAGETYPE_PNG], array_slice(getimagesize(public_path($file)), 0, 3));
        }

        $images = $page->query('//main//img[contains(@src, "/images/facility/")]');
        $this->assertSame(4, $images->length);
        foreach (['hero-grooming', 'hotel-room', 'playroom', 'grooming-room'] as $index => $name) {
            $file = 'images/facility/'.$name.'.webp';
            $image = $images->item($index);
            $this->assertFileExists(public_path($file));
            $this->assertSame(IMAGETYPE_WEBP, getimagesize(public_path($file))[2]);
            $this->assertSame(asset($file), $image->getAttribute('src'));
            $this->assertNotSame('', $image->getAttribute('alt'));
            $this->assertSame($index === 0 ? '' : 'lazy', $image->getAttribute('loading'));
        }
    }
}
