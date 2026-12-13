<?php

namespace Database\Seeders;

use App\Models\FeedSource;
use Illuminate\Database\Seeder;

class FeedSourceSeeder extends Seeder
{
    public function run(): void
    {
        $sources = [
            [
                'title' => 'Tweakers: nieuws',
                'url' => 'https://tweakers.net/feeds/nieuws.xml',
                'site_url' => 'https://tweakers.net/nieuws',
            ],
            [
                'title' => 'YouTube: good watch',
                'url' => 'https://www.youtube.com/feeds/videos.xml?playlist_id=PLJzcKJi1yswDENIS6u2FIXy04kEfN5FNg',
                'site_url' => 'https://www.youtube.com/playlist?list=PLJzcKJi1yswDENIS6u2FIXy04kEfN5FNg',
            ],
            [
                'title' => 'YouTube: nothing really matters',
                'url' => 'https://www.youtube.com/feeds/videos.xml?playlist_id=PLaOmsj3haZXk',
                'site_url' => 'https://www.youtube.com/playlist?list=PLaOmsj3haZXk',
            ],
            [
                'title' => 'Highscores of my boyfriend\'s game: Landloper',
                'url' => 'https://xander.the-hivemind.be/game/feeds/rescue.xml',
                'site_url' => 'https://xander.the-hivemind.be/game/highscores/',
            ],
            [
                'title' => 'Honda Motorcycles: pressreleases',
                'url' => 'https://hondanews.eu/eu/lv/motorcycles/rss/pressreleases/feed.rss',
                'site_url' => 'https://hondanews.eu/eu/lv/motorcycles/media/pressreleases/list',
            ],
        ];

        foreach ($sources as $source) {
            FeedSource::updateOrCreate(['url' => $source['url']], $source);
        }

        FeedSource::whereNotIn('url', array_column($sources, 'url'))->delete();
    }
}
