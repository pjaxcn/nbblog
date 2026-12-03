<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Model\ContentModel;

/**
 * RSS 2.0 订阅
 */
final class FeedController
{
    public function index(Request $request): Response
    {
        $site  = setting();
        $name  = (string) ($site['site.name'] ?? 'nbblog');
        $desc  = (string) ($site['site.description'] ?? '');
        $base  = rtrim((string) ($site['site.url'] ?? ''), '/');

        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
            $base   = $scheme . '://' . $host . \Nb\Core\Request::basePath();
        }

        $items = [];

        try {
            $items = ContentModel::paginate([], 1, 20)['items'];
        } catch (\Throwable) {
            $items = [];
        }

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rss version="2.0"><channel>';
        $xml .= '<title>' . $this->cdata($name) . '</title>';
        $xml .= '<link>' . $this->cdata($base . '/') . '</link>';
        $xml .= '<description>' . $this->cdata($desc) . '</description>';
        $xml .= '<language>zh-CN</language>';
        $xml .= '<lastBuildDate>' . date(DATE_RSS) . '</lastBuildDate>';

        foreach ($items as $item) {
            $url  = $base . (string) $item['url'];
            $time = (string) ($item['published_at'] ?? $item['create_time'] ?? '');

            $xml .= '<item>';
            $xml .= '<title>' . $this->cdata((string) $item['title']) . '</title>';
            $xml .= '<link>' . $this->cdata($url) . '</link>';
            $xml .= '<guid isPermaLink="true">' . $this->cdata($url) . '</guid>';
            $xml .= '<pubDate>' . date(DATE_RSS, $time === '' ? time() : (int) strtotime($time)) . '</pubDate>';
            $xml .= '<description>' . $this->cdata((string) ($item['excerpt'] ?? '')) . '</description>';
            $xml .= '</item>';
        }

        $xml .= '</channel></rss>';

        return new Response($xml, 200, [
            'Content-Type' => 'application/rss+xml; charset=utf-8',
        ]);
    }

    private function cdata(string $text): string
    {
        $text = str_replace([']]>', "\r", "\n"], [']]&gt;', ' ', ' '], $text);

        return '<![CDATA[' . $text . ']]>';
    }
}
