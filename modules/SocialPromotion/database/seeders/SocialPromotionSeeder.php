<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\SocialPromotion\Domain\Enums\ArticleStatus;
use Modules\SocialPromotion\Domain\Enums\PublicationStatus;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Domain\Models\ArticleRevision;
use Modules\SocialPromotion\Domain\Models\Audience;
use Modules\SocialPromotion\Domain\Models\Campaign;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\ClickEvent;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Domain\Models\Link;
use Modules\SocialPromotion\Domain\Models\Post;
use Modules\SocialPromotion\Domain\Models\ReachSnapshot;
use Modules\SocialPromotion\Domain\Services\KeywordMatcher;

/**
 * Demo social promotion content for local and testing environments: channels,
 * campaigns, audiences, keywords, articles, publications, tracked links, click
 * events and daily reach snapshots. Idempotent — safe to run repeatedly.
 *
 * The numbers are generated deterministically so every environment shows the
 * same shape, and every seeded snapshot carries all four counters so the
 * insights summary never renders "not measured" for demo data.
 */
final class SocialPromotionSeeder extends Seeder
{
    private const DEMO_SOURCE = 'demo';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        activity()->withoutLogging(function (): void {
            $channels = $this->seedChannels();
            $campaigns = $this->seedCampaigns();
            $audiences = $this->seedAudiences();
            $keywords = $this->seedKeywords();
            $articles = $this->seedArticles($keywords);
            $posts = $this->seedPosts($channels, $audiences, $keywords);
            $links = $this->seedLinks($posts, $articles);
            $this->seedClicks($links);
            $this->seedReachSnapshots($channels, $campaigns, $posts, $articles, $keywords);
        });
    }

    /**
     * @return array<string, Channel>
     */
    private function seedChannels(): array
    {
        $rows = [
            [
                'code' => 'website',
                'name' => ['ru' => 'Сайт', 'en' => 'Website'],
                'platform' => 'website',
                'status' => 'active',
                'timezone' => 'Europe/Moscow',
                'locale' => 'ru',
                'reach_factor' => 100,
                'base_url' => 'https://example.test',
                'is_active' => true,
            ],
            [
                'code' => 'telegram',
                'name' => ['ru' => 'Telegram-канал', 'en' => 'Telegram channel'],
                'platform' => 'telegram',
                'status' => 'active',
                'timezone' => 'Europe/Moscow',
                'locale' => 'ru',
                'reach_factor' => 140,
                'base_url' => 'https://t.me/example',
                'is_active' => true,
            ],
            [
                'code' => 'vk',
                'name' => ['ru' => 'ВКонтакте', 'en' => 'VK community'],
                'platform' => 'vk',
                'status' => 'active',
                'timezone' => 'Europe/Moscow',
                'locale' => 'ru',
                'reach_factor' => 120,
                'base_url' => 'https://vk.com/example',
                'is_active' => true,
            ],
            [
                'code' => 'linkedin',
                'name' => ['ru' => 'LinkedIn', 'en' => 'LinkedIn page'],
                'platform' => 'linkedin',
                'status' => 'active',
                'timezone' => 'Europe/Amsterdam',
                'locale' => 'en',
                'reach_factor' => 90,
                'base_url' => 'https://www.linkedin.com/company/example',
                'is_active' => true,
            ],
            [
                'code' => 'x',
                'name' => ['ru' => 'X (Twitter)', 'en' => 'X (Twitter)'],
                'platform' => 'x',
                'status' => 'paused',
                'timezone' => 'UTC',
                'locale' => 'en',
                'reach_factor' => 60,
                'base_url' => 'https://x.com/example',
                'is_active' => false,
            ],
        ];

        $channels = [];

        foreach ($rows as $row) {
            $channel = Channel::query()->firstOrNew(['code' => $row['code']]);

            if (! $channel->exists) {
                $channel->fill($row)->save();
            }

            $channels[$row['code']] = $channel;
        }

        return $channels;
    }

    /**
     * @return array<string, Campaign>
     */
    private function seedCampaigns(): array
    {
        $rows = [
            [
                'code' => 'spring-launch',
                'name' => ['ru' => 'Весенний запуск', 'en' => 'Spring launch'],
                'goal' => 'traffic',
                'starts_at' => $this->timestamp(-260),
                'ends_at' => $this->timestamp(-180),
                'is_active' => false,
            ],
            [
                'code' => 'winter-sale',
                'name' => ['ru' => 'Зимняя распродажа', 'en' => 'Winter sale'],
                'goal' => 'conversion',
                'starts_at' => $this->timestamp(-12),
                'ends_at' => $this->timestamp(38),
                'is_active' => true,
            ],
            [
                'code' => 'brand-awareness',
                'name' => ['ru' => 'Узнаваемость бренда', 'en' => 'Brand awareness'],
                'goal' => 'awareness',
                'starts_at' => $this->timestamp(-90),
                'ends_at' => $this->timestamp(95),
                'is_active' => true,
            ],
            [
                'code' => 'loyalty-2026',
                'name' => ['ru' => 'Программа лояльности 2026', 'en' => 'Loyalty programme 2026'],
                'goal' => 'engagement',
                'starts_at' => $this->timestamp(-150),
                'ends_at' => $this->timestamp(60),
                'is_active' => true,
            ],
            [
                'code' => 'back-to-school',
                'name' => ['ru' => 'Снова в школу', 'en' => 'Back to school'],
                'goal' => 'traffic',
                'starts_at' => $this->timestamp(-100),
                'ends_at' => $this->timestamp(-40),
                'is_active' => false,
            ],
        ];

        $campaigns = [];

        foreach ($rows as $row) {
            $campaign = Campaign::query()->firstOrNew(['code' => $row['code']]);

            if (! $campaign->exists) {
                $campaign->fill($row)->save();
            }

            $campaigns[$row['code']] = $campaign;
        }

        return $campaigns;
    }

    /**
     * @return array<string, Audience>
     */
    private function seedAudiences(): array
    {
        $rows = [
            [
                'code' => 'gift-shoppers',
                'name' => ['ru' => 'Покупатели подарков', 'en' => 'Gift shoppers'],
                'description' => ['ru' => 'Клиенты с согласием на маркетинг, интересующиеся подарками.'],
                'locale' => 'en',
                'segment_codes' => [],
                'include_keywords' => ['gift'],
                'negative_keywords' => ['cheap'],
                'consent_required' => true,
                'estimated_size' => 2500,
                'is_active' => true,
            ],
            [
                'code' => 'gift-shoppers-ru',
                'name' => ['ru' => 'Покупатели подарков (RU)', 'en' => 'Gift shoppers (RU)'],
                'description' => ['ru' => 'Розничные и VIP-клиенты, которые ищут подарки к праздникам.'],
                'locale' => 'ru',
                'segment_codes' => ['retail', 'vip'],
                'include_keywords' => ['подарок', 'подарки'],
                'negative_keywords' => ['б/у', 'дешево'],
                'consent_required' => true,
                'estimated_size' => 8400,
                'is_active' => true,
            ],
            [
                'code' => 'winter-shoppers',
                'name' => ['ru' => 'Зимние покупатели', 'en' => 'Winter shoppers'],
                'description' => ['ru' => 'Аудитория новогодних распродаж и подарочных наборов.'],
                'locale' => 'ru',
                'segment_codes' => ['retail'],
                'include_keywords' => ['новый год', 'подарок'],
                'negative_keywords' => ['б/у'],
                'consent_required' => true,
                'estimated_size' => 12400,
                'is_active' => true,
            ],
            [
                'code' => 'b2b-partners',
                'name' => ['ru' => 'B2B-партнёры', 'en' => 'B2B partners'],
                'description' => ['ru' => 'Оптовые клиенты и компании, закупающие корпоративные подарки.'],
                'locale' => 'ru',
                'segment_codes' => ['wholesale'],
                'include_keywords' => ['опт', 'корпоративный', 'b2b'],
                'negative_keywords' => ['розница'],
                'consent_required' => true,
                'estimated_size' => 620,
                'is_active' => true,
            ],
            [
                'code' => 'loyalty-vip',
                'name' => ['ru' => 'VIP-клиенты', 'en' => 'VIP customers'],
                'description' => ['ru' => 'Постоянные клиенты с высокой ценностью заказа.'],
                'locale' => 'ru',
                'segment_codes' => ['vip'],
                'include_keywords' => [],
                'negative_keywords' => ['дешево'],
                'consent_required' => true,
                'estimated_size' => 310,
                'is_active' => true,
            ],
            [
                'code' => 'eco-conscious',
                'name' => ['ru' => 'Эко-осознанные', 'en' => 'Eco-conscious'],
                'description' => ['ru' => 'Покупатели, выбирающие натуральные материалы и переработку.'],
                'locale' => 'en',
                'segment_codes' => ['retail'],
                'include_keywords' => ['eco', 'sustainable', 'natural'],
                'negative_keywords' => ['plastic'],
                'consent_required' => true,
                'estimated_size' => 5200,
                'is_active' => true,
            ],
            [
                'code' => 'winback-2025',
                'name' => ['ru' => 'Возврат клиентов 2025', 'en' => 'Winback 2025'],
                'description' => ['ru' => 'Архивная кампания возврата, больше не используется.'],
                'locale' => 'ru',
                'segment_codes' => ['retail'],
                'include_keywords' => [],
                'negative_keywords' => [],
                'consent_required' => true,
                'estimated_size' => 0,
                'is_active' => false,
            ],
        ];

        $audiences = [];

        foreach ($rows as $row) {
            $audience = Audience::query()->firstOrNew(['code' => $row['code']]);

            if (! $audience->exists) {
                $audience->fill($row)->save();
            }

            $audiences[$row['code']] = $audience;
        }

        return $audiences;
    }

    /**
     * @return array<string, Keyword>
     */
    private function seedKeywords(): array
    {
        $rows = [
            ['phrase' => 'подарок', 'locale' => 'ru', 'match_type' => 'broad', 'intent' => 'include', 'topic' => 'products', 'weight' => 120, 'usage_count' => 14],
            ['phrase' => 'подарок на новый год', 'locale' => 'ru', 'match_type' => 'phrase', 'intent' => 'include', 'topic' => 'products', 'weight' => 160, 'usage_count' => 9],
            ['phrase' => 'набор для творчества', 'locale' => 'ru', 'match_type' => 'phrase', 'intent' => 'include', 'topic' => 'products', 'weight' => 140, 'usage_count' => 6],
            ['phrase' => 'эко товары', 'locale' => 'ru', 'match_type' => 'broad', 'intent' => 'include', 'topic' => 'products', 'weight' => 110, 'usage_count' => 5],
            ['phrase' => 'корпоративные подарки', 'locale' => 'ru', 'match_type' => 'phrase', 'intent' => 'include', 'topic' => 'products', 'weight' => 150, 'usage_count' => 4],
            ['phrase' => 'доставка', 'locale' => 'ru', 'match_type' => 'exact', 'intent' => 'include', 'topic' => 'support', 'weight' => 90, 'usage_count' => 22],
            ['phrase' => 'опт', 'locale' => 'ru', 'match_type' => 'broad', 'intent' => 'include', 'topic' => 'products', 'weight' => 100, 'usage_count' => 7],
            ['phrase' => 'handmade', 'locale' => 'ru', 'match_type' => 'broad', 'intent' => 'include', 'topic' => 'products', 'weight' => 80, 'usage_count' => 4],
            ['phrase' => 'б/у', 'locale' => 'ru', 'match_type' => 'broad', 'intent' => 'negative', 'topic' => 'products', 'weight' => 100, 'usage_count' => 2],
            ['phrase' => 'дешево', 'locale' => 'ru', 'match_type' => 'broad', 'intent' => 'negative', 'topic' => 'products', 'weight' => 100, 'usage_count' => 3],
            ['phrase' => 'gift', 'locale' => 'en', 'match_type' => 'broad', 'intent' => 'include', 'topic' => 'products', 'weight' => 120, 'usage_count' => 11],
            ['phrase' => 'gift guide', 'locale' => 'en', 'match_type' => 'phrase', 'intent' => 'include', 'topic' => 'content', 'weight' => 150, 'usage_count' => 8],
            ['phrase' => 'corporate gifts', 'locale' => 'en', 'match_type' => 'phrase', 'intent' => 'include', 'topic' => 'products', 'weight' => 150, 'usage_count' => 3],
            ['phrase' => 'eco friendly', 'locale' => 'en', 'match_type' => 'broad', 'intent' => 'include', 'topic' => 'products', 'weight' => 110, 'usage_count' => 6],
            ['phrase' => 'cheap', 'locale' => 'en', 'match_type' => 'broad', 'intent' => 'negative', 'topic' => 'products', 'weight' => 100, 'usage_count' => 1],
            ['phrase' => 'geschenk', 'locale' => 'de', 'match_type' => 'broad', 'intent' => 'include', 'topic' => 'products', 'weight' => 110, 'usage_count' => 2],
            ['phrase' => 'geschenkidee', 'locale' => 'de', 'match_type' => 'phrase', 'intent' => 'include', 'topic' => 'content', 'weight' => 120, 'usage_count' => 1],
        ];

        $keywords = [];

        foreach ($rows as $row) {
            $normalized = KeywordMatcher::normalize($row['phrase']);
            $keyword = Keyword::query()->firstOrNew([
                'locale' => $row['locale'],
                'normalized' => $normalized,
                'match_type' => $row['match_type'],
                'intent' => $row['intent'],
            ]);

            if (! $keyword->exists) {
                $keyword->fill($row + ['normalized' => $normalized, 'is_active' => true])->save();
            }

            $keywords[$row['phrase']] = $keyword;
        }

        return $keywords;
    }

    /**
     * @param  array<string, Keyword>  $keywords
     * @return array<string, Article> keyed by "locale:slug"
     */
    private function seedArticles(array $keywords): array
    {
        $articles = [];

        foreach ($this->articleRows() as $row) {
            $article = Article::query()->firstOrNew([
                'locale' => $row['locale'],
                'slug' => $row['slug'],
            ]);

            if (! $article->exists) {
                $article->forceFill([
                    'locale' => $row['locale'],
                    'slug' => $row['slug'],
                    'title' => $row['title'],
                    'excerpt' => $row['excerpt'],
                    'body' => $row['body'],
                    'content_format' => 'markdown',
                    'seo_title' => $row['seo_title'],
                    'seo_description' => $row['seo_description'],
                    'cover_url' => $row['cover_url'],
                    'is_featured' => $row['is_featured'],
                    'allow_comments' => $row['allow_comments'],
                    'status' => $row['status'],
                    'reading_minutes' => $row['reading_minutes'],
                    'views_count' => $row['views_count'],
                    'version' => $row['version'],
                    'published_at' => $this->timestamp($row['published_at_days']),
                    'scheduled_at' => $this->timestamp($row['scheduled_at_days']),
                ])->save();

                for ($version = 1; $version <= $row['version']; $version++) {
                    ArticleRevision::query()->create([
                        'article_id' => $article->id,
                        'version' => $version,
                        'title' => $row['title'],
                        'excerpt' => $row['excerpt'],
                        'body' => $row['body'],
                        'seo_title' => $row['seo_title'],
                        'seo_description' => $row['seo_description'],
                        'reason' => $version === 1 ? 'Первоначальный черновик' : 'Редакторская правка',
                    ]);
                }
            }

            $article->keywords()->syncWithoutDetaching(
                $this->keywordIds($keywords, $row['keywords']),
            );

            $articles[$row['locale'].':'.$row['slug']] = $article;
        }

        return $articles;
    }

    /**
     * @param  array<string, Channel>  $channels
     * @param  array<string, Audience>  $audiences
     * @param  array<string, Keyword>  $keywords
     * @return array<string, Post>
     */
    private function seedPosts(array $channels, array $audiences, array $keywords): array
    {
        $posts = [];

        foreach ($this->postRows() as $row) {
            $post = Post::query()->firstOrNew(['slug' => $row['slug']]);

            if (! $post->exists) {
                $post->forceFill([
                    'slug' => $row['slug'],
                    'channel_id' => $channels[$row['channel']]->id,
                    'campaign_code' => $row['campaign'],
                    'audience_id' => isset($row['audience']) ? $audiences[$row['audience']]->id : null,
                    'title' => $row['title'],
                    'caption' => $row['caption'],
                    'media' => $row['media'],
                    'link_url' => $row['link_url'],
                    'utm_source' => $row['utm_source'],
                    'utm_medium' => $row['utm_medium'],
                    'utm_campaign' => $row['utm_campaign'],
                    'utm_term' => $row['utm_term'],
                    'utm_content' => $row['slug'],
                    'status' => $row['status'],
                    'scheduled_at' => $this->timestamp($row['scheduled_at_days']),
                    'published_at' => $this->timestamp($row['published_at_days']),
                    'estimated_reach' => $row['estimated_reach'],
                    'actual_reach' => $row['actual_reach'],
                    'impressions' => $row['impressions'],
                    'clicks' => $row['clicks'],
                    'engagements' => $row['engagements'],
                    'approved_at' => $this->approvedAt($row['status']),
                    'approval_note' => $row['approval_note'] ?? null,
                    'published_external_id' => $row['status'] === PublicationStatus::Published ? 'demo-'.$row['slug'] : null,
                    'failure_reason' => $row['failure_reason'] ?? null,
                ])->save();
            }

            $post->keywords()->syncWithoutDetaching(
                $this->keywordIds($keywords, $row['keywords']),
            );

            $posts[$row['slug']] = $post;
        }

        return $posts;
    }

    /**
     * @param  array<string, Post>  $posts
     * @param  array<string, Article>  $articles
     * @return array<string, Link>
     */
    private function seedLinks(array $posts, array $articles): array
    {
        $links = [];

        foreach ($this->postRows() as $row) {
            $post = $posts[$row['slug']];
            $article = isset($row['article']) ? ($articles[$row['article']] ?? null) : null;

            $link = Link::query()->updateOrCreate(
                ['slug' => 'p-'.$row['slug']],
                [
                    'target_url' => $row['link_url'],
                    'post_id' => $post->id,
                    'article_id' => $article?->id,
                    'utm' => [
                        'utm_source' => $row['utm_source'],
                        'utm_medium' => $row['utm_medium'],
                        'utm_campaign' => $row['utm_campaign'],
                        'utm_term' => $row['utm_term'],
                        'utm_content' => $row['slug'],
                    ],
                    'is_active' => $row['status'] === PublicationStatus::Published,
                ],
            );

            $links[$link->slug] = $link;
        }

        foreach ($this->articleRows() as $row) {
            if ($row['status'] !== ArticleStatus::Published) {
                continue;
            }

            $article = $articles[$row['locale'].':'.$row['slug']];

            $link = Link::query()->updateOrCreate(
                ['slug' => 'a-'.$row['locale'].'-'.$row['slug']],
                [
                    'target_url' => $this->articleUrl($row['locale'], $row['slug']),
                    'post_id' => null,
                    'article_id' => $article->id,
                    'utm' => [
                        'utm_source' => 'website',
                        'utm_medium' => 'organic',
                        'utm_campaign' => 'content',
                        'utm_term' => $row['keywords'][0] ?? null,
                        'utm_content' => $row['slug'],
                    ],
                    'is_active' => true,
                ],
            );

            $links[$link->slug] = $link;
        }

        return $links;
    }

    /**
     * @param  array<string, Link>  $links
     */
    private function seedClicks(array $links): void
    {
        foreach ($links as $link) {
            if (! $link->is_active) {
                continue;
            }

            $keywordId = $this->firstKeywordId($link);
            $count = 16 + (($link->id * 13) % 46);

            for ($index = 0; $index < $count; $index++) {
                ClickEvent::query()->firstOrCreate(
                    [
                        'link_id' => $link->id,
                        'click_key' => 'demo-'.$link->id.'-'.$index,
                    ],
                    [
                        'keyword_id' => $keywordId,
                        'occurred_at' => Carbon::now()
                            ->subDays(($index * 3 + $link->id) % 30)
                            ->subMinutes(($index * 37 + $link->id) % 240),
                    ],
                );
            }
        }
    }

    /**
     * @param  array<string, Channel>  $channels
     * @param  array<string, Campaign>  $campaigns
     * @param  array<string, Post>  $posts
     * @param  array<string, Article>  $articles
     * @param  array<string, Keyword>  $keywords
     */
    private function seedReachSnapshots(
        array $channels,
        array $campaigns,
        array $posts,
        array $articles,
        array $keywords,
    ): void {
        foreach ($channels as $channel) {
            $this->snapshots('channel', (int) $channel->id, 30, (int) $channel->reach_factor * 9);
        }

        foreach ($campaigns as $campaign) {
            $this->snapshots('campaign', (int) $campaign->id, 30, 480 + (int) $campaign->id * 70);
        }

        foreach ($posts as $post) {
            $this->snapshots('post', (int) $post->id, 21, max(90, intdiv((int) $post->estimated_reach, 24)));
        }

        foreach ($articles as $article) {
            $this->snapshots('article', (int) $article->id, 21, max(40, intdiv((int) $article->views_count, 30)));
        }

        foreach ($keywords as $keyword) {
            $this->snapshots('keyword', (int) $keyword->id, 14, 80 + (int) $keyword->weight * 2);
        }
    }

    private function snapshots(string $scopeType, int $scopeId, int $days, int $baseReach): void
    {
        $today = Carbon::now()->startOfDay();

        for ($offset = 0; $offset < $days; $offset++) {
            $wave = (int) round(sin(($offset + $scopeId) / 3.2) * $baseReach * 0.18);
            $jitter = (($scopeId * 37 + $offset * 53) % 101) - 50;
            $reach = max(0, $baseReach + $wave + $jitter);
            $impressions = max($reach, (int) round($reach * 1.55));
            $clicks = (int) round($impressions * (0.7 + (($scopeId + $offset) % 8) / 10) / 100);
            $engagements = (int) round($reach * 0.06);

            ReachSnapshot::query()->updateOrCreate(
                [
                    'scope_type' => $scopeType,
                    'scope_id' => $scopeId,
                    'date' => $today->copy()->subDays($offset)->toDateString(),
                    'source' => 'manual',
                    'source_ref' => self::DEMO_SOURCE,
                ],
                [
                    'reach' => $reach,
                    'impressions' => $impressions,
                    'clicks' => $clicks,
                    'engagements' => $engagements,
                ],
            );
        }
    }

    /**
     * @param  array<string, Keyword>  $keywords
     * @param  list<string>  $phrases
     * @return list<int>
     */
    private function keywordIds(array $keywords, array $phrases): array
    {
        $ids = [];

        foreach ($phrases as $phrase) {
            if (isset($keywords[$phrase])) {
                $ids[] = (int) $keywords[$phrase]->id;
            }
        }

        return $ids;
    }

    private function firstKeywordId(Link $link): ?int
    {
        $id = match (true) {
            $link->post_id !== null => Post::query()->find($link->post_id)?->keywords()->value('social_keywords.id'),
            $link->article_id !== null => Article::query()->find($link->article_id)?->keywords()->value('social_keywords.id'),
            default => null,
        };

        return $id === null ? null : (int) $id;
    }

    private function approvedAt(PublicationStatus $status): ?Carbon
    {
        return in_array($status, [PublicationStatus::Approved, PublicationStatus::Scheduled, PublicationStatus::Published], true)
            ? $this->timestamp(-1)
            : null;
    }

    private function timestamp(?int $dayOffset): ?Carbon
    {
        return $dayOffset === null ? null : Carbon::now()->addDays($dayOffset)->setTime(10, 0);
    }

    private function articleUrl(string $locale, string $slug): string
    {
        return 'https://example.test/blog/'.$locale.'/'.$slug;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function articleRows(): array
    {
        return [
            [
                'locale' => 'ru',
                'slug' => 'kak-vybrat-podarok',
                'status' => ArticleStatus::Published,
                'title' => ['ru' => 'Как выбрать подарок, который действительно пригодится', 'en' => 'How to choose a gift that actually gets used'],
                'excerpt' => ['ru' => 'Пять вопросов, которые стоит задать себе перед покупкой подарка.', 'en' => 'Five questions to ask before buying a gift.'],
                'body' => [
                    'ru' => "## Начните с получателя\n\nПодумайте, чем человек пользуется каждый день, и отталкивайтесь от его привычек, а не от витрины магазина.\n\n## Задайте бюджет\n\nПодарок не обязан быть дорогим. Спокойный бюджет помогает выбрать вещь, а не оправдание.\n\n## Проверьте детали\n\nУточните размер, материал и срок доставки — так подарок не превратится в хлопоты.",
                    'en' => "## Start with the recipient\n\nThink about what the person uses every day and build from their habits, not from the shop window.\n\n## Set a budget\n\nA gift does not have to be expensive. A calm budget helps you choose an object instead of an excuse.\n\n## Check the details\n\nConfirm size, material and delivery time so the gift does not become a chore.",
                ],
                'seo_title' => ['ru' => 'Как выбрать подарок — практический гид', 'en' => 'How to choose a gift — a practical guide'],
                'seo_description' => ['ru' => 'Практический гид по выбору подарка: получатель, бюджет, детали.', 'en' => 'A practical gift guide: recipient, budget, details.'],
                'cover_url' => 'https://example.test/media/articles/kak-vybrat-podarok.jpg',
                'is_featured' => true,
                'allow_comments' => true,
                'reading_minutes' => 5,
                'views_count' => 2840,
                'version' => 2,
                'published_at_days' => -20,
                'scheduled_at_days' => null,
                'keywords' => ['подарок', 'подарок на новый год'],
            ],
            [
                'locale' => 'ru',
                'slug' => 'podarki-na-novyy-god',
                'status' => ArticleStatus::Published,
                'title' => ['ru' => '10 идей подарков на Новый год', 'en' => 'Ten New Year gift ideas'],
                'excerpt' => ['ru' => 'Подборка подарков для семьи, друзей и коллег — с разным бюджетом.', 'en' => 'A selection of gifts for family, friends and colleagues at different budgets.'],
                'body' => [
                    'ru' => "## Для дома\n\nТёплый плед, свечи и набор посуды — универсальные варианты, которые пригодятся зимой.\n\n## Для творчества\n\nНаборы для рисования и рукоделия подходят и детям, и взрослым.\n\n## Для коллег\n\nНебольшие съедобные наборы и открытки с личным текстом работают лучше формальных сувениров.",
                    'en' => "## For home\n\nA warm throw, candles and a tableware set are universal options for winter.\n\n## For creativity\n\nDrawing and craft kits suit both children and adults.\n\n## For colleagues\n\nSmall food sets and cards with a personal note work better than formal souvenirs.",
                ],
                'seo_title' => ['ru' => '10 идей подарков на Новый год', 'en' => 'Ten New Year gift ideas'],
                'seo_description' => ['ru' => 'Подборка новогодних подарков для семьи, друзей и коллег.', 'en' => 'New Year gift ideas for family, friends and colleagues.'],
                'cover_url' => 'https://example.test/media/articles/podarki-na-novyy-god.jpg',
                'is_featured' => true,
                'allow_comments' => true,
                'reading_minutes' => 6,
                'views_count' => 5120,
                'version' => 1,
                'published_at_days' => -8,
                'scheduled_at_days' => null,
                'keywords' => ['подарок на новый год', 'подарок'],
            ],
            [
                'locale' => 'ru',
                'slug' => 'nabory-dlya-tvorchestva',
                'status' => ArticleStatus::Published,
                'title' => ['ru' => 'Наборы для творчества: с чего начать', 'en' => 'Creative kits: where to start'],
                'excerpt' => ['ru' => 'Как выбрать набор, который не отправится пылиться на полку.', 'en' => 'How to choose a kit that will not gather dust on a shelf.'],
                'body' => [
                    'ru' => "## Уровень сложности\n\nДля первого опыта выбирайте наборы с понятной инструкцией и небольшим количеством материалов.\n\n## Материалы\n\nНатуральные материалы приятнее в работе и реже вызывают раздражение.\n\n## Место для хранения\n\nПроверьте, поместится ли набор в квартире и легко ли убрать его после занятия.",
                    'en' => "## Difficulty level\n\nFor a first experience choose kits with clear instructions and a small amount of materials.\n\n## Materials\n\nNatural materials feel better to work with and are less likely to irritate.\n\n## Storage\n\nCheck that the kit fits in the home and is easy to put away after a session.",
                ],
                'seo_title' => ['ru' => 'Наборы для творчества: как выбрать', 'en' => 'Creative kits: how to choose'],
                'seo_description' => ['ru' => 'Советы по выбору набора для творчества для первого опыта.', 'en' => 'Tips for choosing a creative kit for a first experience.'],
                'cover_url' => 'https://example.test/media/articles/nabory-dlya-tvorchestva.jpg',
                'is_featured' => false,
                'allow_comments' => false,
                'reading_minutes' => 4,
                'views_count' => 1260,
                'version' => 1,
                'published_at_days' => -35,
                'scheduled_at_days' => null,
                'keywords' => ['набор для творчества', 'handmade'],
            ],
            [
                'locale' => 'ru',
                'slug' => 'ekotovary-dlya-doma',
                'status' => ArticleStatus::Review,
                'title' => ['ru' => 'Экотовары для дома: что действительно работает', 'en' => 'Eco home goods: what actually works'],
                'excerpt' => ['ru' => 'Разбираем материалы и привычки, которые снижают количество отходов.', 'en' => 'Looking at materials and habits that reduce waste.'],
                'body' => [
                    'ru' => "## Материалы\n\nБамбук, стекло и небелёный хлопок служат дольше одноразовых аналогов.\n\n## Привычки\n\nПокупка реже и лучше обычно даёт больше эффекта, чем замена всех предметов сразу.",
                    'en' => "## Materials\n\nBamboo, glass and unbleached cotton last longer than disposable alternatives.\n\n## Habits\n\nBuying less and better usually has more effect than replacing every item at once.",
                ],
                'seo_title' => ['ru' => 'Экотовары для дома', 'en' => 'Eco home goods'],
                'seo_description' => ['ru' => 'Какие эко-материалы действительно практичны для дома.', 'en' => 'Which eco materials are genuinely practical at home.'],
                'cover_url' => 'https://example.test/media/articles/ekotovary-dlya-doma.jpg',
                'is_featured' => false,
                'allow_comments' => false,
                'reading_minutes' => 4,
                'views_count' => 0,
                'version' => 2,
                'published_at_days' => null,
                'scheduled_at_days' => null,
                'keywords' => ['эко товары'],
            ],
            [
                'locale' => 'ru',
                'slug' => 'korporativnye-podarki-gid',
                'status' => ArticleStatus::Scheduled,
                'title' => ['ru' => 'Корпоративные подарки: гид для B2B', 'en' => 'Corporate gifting: a B2B guide'],
                'excerpt' => ['ru' => 'Как выбрать подарки партнёрам и не нарушить бюджет.', 'en' => 'How to choose partner gifts without breaking the budget.'],
                'body' => [
                    'ru' => "## Сегментируйте получателей\n\nПартнёрам, клиентам и сотрудникам нужны разные подарки.\n\n## Соблюдайте регламенты\n\nПроверьте ограничения по стоимости и брендированию.\n\n## Планируйте заранее\n\nЗаказы на декабрь лучше оформлять в октябре.",
                    'en' => "## Segment recipients\n\nPartners, customers and employees need different gifts.\n\n## Follow the rules\n\nCheck value limits and branding requirements.\n\n## Plan ahead\n\nDecember orders should be placed in October.",
                ],
                'seo_title' => ['ru' => 'Корпоративные подарки: гид для B2B', 'en' => 'Corporate gifting: a B2B guide'],
                'seo_description' => ['ru' => 'Гид по корпоративным подаркам для партнёров и клиентов.', 'en' => 'A guide to corporate gifts for partners and customers.'],
                'cover_url' => 'https://example.test/media/articles/korporativnye-podarki.jpg',
                'is_featured' => false,
                'allow_comments' => false,
                'reading_minutes' => 5,
                'views_count' => 0,
                'version' => 1,
                'published_at_days' => null,
                'scheduled_at_days' => 4,
                'keywords' => ['корпоративные подарки', 'опт'],
            ],
            [
                'locale' => 'ru',
                'slug' => 'chernovik-idei-2027',
                'status' => ArticleStatus::Draft,
                'title' => ['ru' => 'Черновик: идеи подарков 2027', 'en' => 'Draft: gift ideas for 2027'],
                'excerpt' => ['ru' => 'Рабочий черновик, который пока не готов к публикации.'],
                'body' => [
                    'ru' => "## Список идей\n\nСобрать заметки по трендам и проверить наличие товаров до начала сезона.",
                    'en' => "## Idea list\n\nCollect trend notes and check product availability before the season.",
                ],
                'seo_title' => [],
                'seo_description' => [],
                'cover_url' => null,
                'is_featured' => false,
                'allow_comments' => false,
                'reading_minutes' => 2,
                'views_count' => 0,
                'version' => 1,
                'published_at_days' => null,
                'scheduled_at_days' => null,
                'keywords' => [],
            ],
            [
                'locale' => 'en',
                'slug' => 'gift-guide-en',
                'status' => ArticleStatus::Published,
                'title' => ['en' => 'How to choose a gift', 'ru' => 'Как выбрать подарок'],
                'excerpt' => ['en' => 'A practical guide to choosing a gift.', 'ru' => 'Практический гид по выбору подарка.'],
                'body' => [
                    'en' => "## Start with the recipient\n\nThink about what the person uses every day.\n\n## Set a budget\n\nA calm budget helps you choose an object instead of an excuse.",
                    'ru' => "## Начните с получателя\n\nПодумайте, чем человек пользуется каждый день.\n\n## Задайте бюджет\n\nСпокойный бюджет помогает выбрать вещь, а не оправдание.",
                ],
                'seo_title' => ['en' => 'Gift guide', 'ru' => 'Гид по подаркам'],
                'seo_description' => ['en' => 'Practical gift selection guide.', 'ru' => 'Практический гид по выбору подарка.'],
                'cover_url' => 'https://example.test/media/articles/gift-guide-en.jpg',
                'is_featured' => false,
                'allow_comments' => true,
                'reading_minutes' => 3,
                'views_count' => 1740,
                'version' => 1,
                'published_at_days' => -45,
                'scheduled_at_days' => null,
                'keywords' => ['gift', 'gift guide'],
            ],
            [
                'locale' => 'en',
                'slug' => 'corporate-gifting-guide',
                'status' => ArticleStatus::Approved,
                'title' => ['en' => 'Corporate gifting guide', 'ru' => 'Гид по корпоративным подаркам'],
                'excerpt' => ['en' => 'A checklist for gifting partners, customers and employees.', 'ru' => 'Чек-лист подарков для партнёров, клиентов и сотрудников.'],
                'body' => [
                    'en' => "## Segment the audience\n\nPartners, customers and employees need different gifts.\n\n## Mind the policy\n\nCheck value limits and branding rules before ordering.",
                    'ru' => "## Разделите аудитории\n\nПартнёрам, клиентам и сотрудникам нужны разные подарки.\n\n## Учтите политику\n\nПроверьте ограничения по стоимости и брендированию до заказа.",
                ],
                'seo_title' => ['en' => 'Corporate gifting guide', 'ru' => 'Гид по корпоративным подаркам'],
                'seo_description' => ['en' => 'A practical checklist for corporate gifting.', 'ru' => 'Практический чек-лист корпоративных подарков.'],
                'cover_url' => 'https://example.test/media/articles/corporate-gifting-guide.jpg',
                'is_featured' => false,
                'allow_comments' => false,
                'reading_minutes' => 4,
                'views_count' => 0,
                'version' => 1,
                'published_at_days' => null,
                'scheduled_at_days' => null,
                'keywords' => ['corporate gifts', 'gift'],
            ],
            [
                'locale' => 'en',
                'slug' => 'sustainable-home',
                'status' => ArticleStatus::Archived,
                'title' => ['en' => 'Sustainable home essentials', 'ru' => 'Экотовары для дома'],
                'excerpt' => ['en' => 'An archived overview of low-waste home goods.', 'ru' => 'Архивный обзор экотоваров для дома.'],
                'body' => [
                    'en' => "## Materials that last\n\nBamboo, glass and unbleached cotton are durable alternatives.\n\n## Buying less and better\n\nReplacing items only when they wear out has the largest effect.",
                    'ru' => "## Долговечные материалы\n\nБамбук, стекло и небелёный хлопок служат дольше.\n\n## Покупать реже и лучше\n\nЗамена вещей только по износу даёт наибольший эффект.",
                ],
                'seo_title' => ['en' => 'Sustainable home essentials', 'ru' => 'Экотовары для дома'],
                'seo_description' => ['en' => 'An archived overview of low-waste home goods.', 'ru' => 'Архивный обзор экотоваров для дома.'],
                'cover_url' => 'https://example.test/media/articles/sustainable-home.jpg',
                'is_featured' => false,
                'allow_comments' => false,
                'reading_minutes' => 3,
                'views_count' => 980,
                'version' => 1,
                'published_at_days' => -120,
                'scheduled_at_days' => null,
                'keywords' => ['eco friendly'],
            ],
            [
                'locale' => 'de',
                'slug' => 'geschenkideen-winter',
                'status' => ArticleStatus::Draft,
                'title' => ['de' => 'Geschenkideen für den Winter', 'en' => 'Winter gift ideas'],
                'excerpt' => ['de' => 'Eine kurze Sammlung von Geschenkideen für die kalte Jahreszeit.', 'en' => 'A short collection of gift ideas for the cold season.'],
                'body' => [
                    'de' => "## Für zu Hause\n\nWarme Decken, Kerzen und Geschirr sind praktische Geschenke für den Winter.",
                    'en' => "## For home\n\nWarm throws, candles and tableware are practical gifts for winter.",
                ],
                'seo_title' => ['de' => 'Geschenkideen für den Winter', 'en' => 'Winter gift ideas'],
                'seo_description' => ['de' => 'Geschenkideen für die kalte Jahreszeit.', 'en' => 'Gift ideas for the cold season.'],
                'cover_url' => null,
                'is_featured' => false,
                'allow_comments' => false,
                'reading_minutes' => 2,
                'views_count' => 0,
                'version' => 1,
                'published_at_days' => null,
                'scheduled_at_days' => null,
                'keywords' => ['geschenkidee'],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function postRows(): array
    {
        return [
            [
                'slug' => 'website-winter-gift-guide',
                'channel' => 'website',
                'campaign' => 'winter-sale',
                'audience' => 'gift-shoppers-ru',
                'status' => PublicationStatus::Published,
                'title' => ['ru' => 'Гид по зимним подаркам', 'en' => 'The winter gift guide'],
                'caption' => ['ru' => 'Собрали подарки, которые действительно пригодятся.', 'en' => 'Gifts that actually get used.'],
                'media' => ['https://example.test/media/posts/website-winter-gift-guide.jpg'],
                'link_url' => 'https://example.test/blog/ru/podarki-na-novyy-god',
                'article' => 'ru:podarki-na-novyy-god',
                'utm_source' => 'website',
                'utm_medium' => 'social',
                'utm_campaign' => 'winter-sale',
                'utm_term' => 'подарок на новый год',
                'estimated_reach' => 5400,
                'actual_reach' => 5120,
                'impressions' => 8340,
                'clicks' => 71,
                'engagements' => 312,
                'published_at_days' => -8,
                'scheduled_at_days' => null,
                'keywords' => ['подарок на новый год', 'подарок'],
            ],
            [
                'slug' => 'website-corporate-gifts',
                'channel' => 'website',
                'campaign' => 'brand-awareness',
                'audience' => 'b2b-partners',
                'status' => PublicationStatus::Published,
                'title' => ['ru' => 'Корпоративные подарки для партнёров', 'en' => 'Corporate gifts for partners'],
                'caption' => ['ru' => 'Как выбрать подарки, которые не стыдно вручить партнёру.', 'en' => 'How to choose gifts you are not ashamed to hand to a partner.'],
                'media' => ['https://example.test/media/posts/website-corporate-gifts.jpg'],
                'link_url' => 'https://example.test/blog/ru/kak-vybrat-podarok',
                'article' => 'ru:kak-vybrat-podarok',
                'utm_source' => 'website',
                'utm_medium' => 'social',
                'utm_campaign' => 'brand-awareness',
                'utm_term' => 'корпоративные подарки',
                'estimated_reach' => 2100,
                'actual_reach' => 1980,
                'impressions' => 3040,
                'clicks' => 39,
                'engagements' => 121,
                'published_at_days' => -18,
                'scheduled_at_days' => null,
                'keywords' => ['корпоративные подарки', 'опт'],
            ],
            [
                'slug' => 'website-eco-home',
                'channel' => 'website',
                'campaign' => 'brand-awareness',
                'audience' => 'eco-conscious',
                'status' => PublicationStatus::Draft,
                'title' => ['ru' => 'Экотовары для дома: подборка', 'en' => 'Eco home goods: a selection'],
                'caption' => ['ru' => 'Черновик подборки экотоваров для дома.', 'en' => 'Draft selection of eco home goods.'],
                'media' => [],
                'link_url' => 'https://example.test/blog/ru/ekotovary-dlya-doma',
                'article' => 'ru:ekotovary-dlya-doma',
                'utm_source' => 'website',
                'utm_medium' => 'social',
                'utm_campaign' => 'brand-awareness',
                'utm_term' => 'эко товары',
                'estimated_reach' => 3120,
                'actual_reach' => 0,
                'impressions' => 0,
                'clicks' => 0,
                'engagements' => 0,
                'published_at_days' => null,
                'scheduled_at_days' => null,
                'keywords' => ['эко товары'],
            ],
            [
                'slug' => 'telegram-advent-ideas',
                'channel' => 'telegram',
                'campaign' => 'winter-sale',
                'audience' => 'winter-shoppers',
                'status' => PublicationStatus::Published,
                'title' => ['ru' => 'Адвент-календарь: 24 идеи подарков', 'en' => 'Advent calendar: 24 gift ideas'],
                'caption' => ['ru' => 'Каждый день — одна идея подарка до самого праздника.', 'en' => 'One gift idea every day until the holiday.'],
                'media' => ['https://example.test/media/posts/telegram-advent-ideas.jpg'],
                'link_url' => 'https://example.test/blog/ru/podarki-na-novyy-god',
                'article' => 'ru:podarki-na-novyy-god',
                'utm_source' => 'telegram',
                'utm_medium' => 'social',
                'utm_campaign' => 'winter-sale',
                'utm_term' => 'подарок',
                'estimated_reach' => 4200,
                'actual_reach' => 4370,
                'impressions' => 6120,
                'clicks' => 96,
                'engagements' => 540,
                'published_at_days' => -3,
                'scheduled_at_days' => null,
                'keywords' => ['подарок', 'подарок на новый год'],
            ],
            [
                'slug' => 'telegram-new-year-sets',
                'channel' => 'telegram',
                'campaign' => 'winter-sale',
                'audience' => 'gift-shoppers-ru',
                'status' => PublicationStatus::Scheduled,
                'title' => ['ru' => 'Новогодние наборы уже в наличии', 'en' => 'New Year sets are in stock'],
                'caption' => ['ru' => 'Показываем наборы, которые успеют приехать до праздника.', 'en' => 'Sets that will arrive before the holiday.'],
                'media' => ['https://example.test/media/posts/telegram-new-year-sets.jpg'],
                'link_url' => 'https://example.test/catalog/new-year-sets',
                'utm_source' => 'telegram',
                'utm_medium' => 'social',
                'utm_campaign' => 'winter-sale',
                'utm_term' => 'набор для творчества',
                'estimated_reach' => 5880,
                'actual_reach' => 0,
                'impressions' => 0,
                'clicks' => 0,
                'engagements' => 0,
                'published_at_days' => null,
                'scheduled_at_days' => 2,
                'keywords' => ['набор для творчества', 'подарок'],
            ],
            [
                'slug' => 'telegram-corporate',
                'channel' => 'telegram',
                'campaign' => 'brand-awareness',
                'audience' => 'b2b-partners',
                'status' => PublicationStatus::Review,
                'title' => ['ru' => 'Корпоративным клиентам: подарки под ключ', 'en' => 'For corporate clients: turnkey gifting'],
                'caption' => ['ru' => 'Черновик поста для B2B-аудитории.', 'en' => 'Draft post for the B2B audience.'],
                'media' => [],
                'link_url' => 'https://example.test/b2b/corporate-gifts',
                'utm_source' => 'telegram',
                'utm_medium' => 'social',
                'utm_campaign' => 'brand-awareness',
                'utm_term' => 'опт',
                'estimated_reach' => 840,
                'actual_reach' => 0,
                'impressions' => 0,
                'clicks' => 0,
                'engagements' => 0,
                'published_at_days' => null,
                'scheduled_at_days' => null,
                'keywords' => ['корпоративные подарки', 'опт'],
            ],
            [
                'slug' => 'telegram-handmade',
                'channel' => 'telegram',
                'campaign' => 'loyalty-2026',
                'audience' => 'loyalty-vip',
                'status' => PublicationStatus::Published,
                'title' => ['ru' => 'Handmade-подарки для постоянных клиентов', 'en' => 'Handmade gifts for loyal customers'],
                'caption' => ['ru' => 'Небольшая подборка ручной работы для тех, кто с нами давно.', 'en' => 'A small handmade selection for long-time customers.'],
                'media' => ['https://example.test/media/posts/telegram-handmade.jpg'],
                'link_url' => 'https://example.test/blog/ru/nabory-dlya-tvorchestva',
                'article' => 'ru:nabory-dlya-tvorchestva',
                'utm_source' => 'telegram',
                'utm_medium' => 'social',
                'utm_campaign' => 'loyalty-2026',
                'utm_term' => 'handmade',
                'estimated_reach' => 1260,
                'actual_reach' => 1180,
                'impressions' => 1740,
                'clicks' => 44,
                'engagements' => 188,
                'published_at_days' => -25,
                'scheduled_at_days' => null,
                'keywords' => ['handmade', 'набор для творчества'],
            ],
            [
                'slug' => 'vk-gift-marathon',
                'channel' => 'vk',
                'campaign' => 'winter-sale',
                'audience' => 'winter-shoppers',
                'status' => PublicationStatus::Published,
                'title' => ['ru' => 'Марафон подарков: участвуйте', 'en' => 'Gift marathon: join in'],
                'caption' => ['ru' => 'Неделя идей и скидок на подарки.', 'en' => 'A week of gift ideas and discounts.'],
                'media' => ['https://example.test/media/posts/vk-gift-marathon.jpg'],
                'link_url' => 'https://example.test/catalog/gifts',
                'utm_source' => 'vk',
                'utm_medium' => 'social',
                'utm_campaign' => 'winter-sale',
                'utm_term' => 'подарок',
                'estimated_reach' => 4680,
                'actual_reach' => 4910,
                'impressions' => 7020,
                'clicks' => 118,
                'engagements' => 620,
                'published_at_days' => -5,
                'scheduled_at_days' => null,
                'keywords' => ['подарок', 'подарок на новый год'],
            ],
            [
                'slug' => 'vk-eco',
                'channel' => 'vk',
                'campaign' => 'brand-awareness',
                'audience' => 'eco-conscious',
                'status' => PublicationStatus::Approved,
                'title' => ['ru' => 'Эко-подарки: материалы и идеи', 'en' => 'Eco gifts: materials and ideas'],
                'caption' => ['ru' => 'Что выбрать, если хочется подарить что-то бережное к природе.', 'en' => 'What to choose when you want a gift that is gentle on nature.'],
                'media' => ['https://example.test/media/posts/vk-eco.jpg'],
                'link_url' => 'https://example.test/blog/ru/ekotovary-dlya-doma',
                'article' => 'ru:ekotovary-dlya-doma',
                'utm_source' => 'vk',
                'utm_medium' => 'social',
                'utm_campaign' => 'brand-awareness',
                'utm_term' => 'эко товары',
                'estimated_reach' => 3360,
                'actual_reach' => 0,
                'impressions' => 0,
                'clicks' => 0,
                'engagements' => 0,
                'published_at_days' => null,
                'scheduled_at_days' => null,
                'keywords' => ['эко товары'],
            ],
            [
                'slug' => 'vk-school-promo',
                'channel' => 'vk',
                'campaign' => 'back-to-school',
                'audience' => 'winter-shoppers',
                'status' => PublicationStatus::Failed,
                'title' => ['ru' => 'Школьная акция', 'en' => 'Back-to-school promotion'],
                'caption' => ['ru' => 'Публикация не прошла модерацию площадки.', 'en' => 'The platform rejected the publication.'],
                'media' => ['https://example.test/media/posts/vk-school-promo.mp4'],
                'link_url' => 'https://example.test/catalog/school',
                'utm_source' => 'vk',
                'utm_medium' => 'social',
                'utm_campaign' => 'back-to-school',
                'utm_term' => 'набор для творчества',
                'estimated_reach' => 2800,
                'actual_reach' => 0,
                'impressions' => 0,
                'clicks' => 0,
                'engagements' => 0,
                'published_at_days' => null,
                'scheduled_at_days' => null,
                'failure_reason' => 'Площадка отклонила видео: превышен размер файла.',
                'keywords' => ['набор для творчества'],
            ],
            [
                'slug' => 'linkedin-b2b-gifting',
                'channel' => 'linkedin',
                'campaign' => 'brand-awareness',
                'audience' => 'b2b-partners',
                'status' => PublicationStatus::Published,
                'title' => ['en' => 'Why corporate gifting deserves a process', 'ru' => 'Почему корпоративные подарки заслуживают процесса'],
                'caption' => ['en' => 'A repeatable process beats a last-minute shopping spree.', 'ru' => 'Повторяемый процесс лучше последнего дня перед дедлайном.'],
                'media' => ['https://example.test/media/posts/linkedin-b2b-gifting.jpg'],
                'link_url' => 'https://example.test/blog/ru/korporativnye-podarki-gid',
                'article' => 'ru:korporativnye-podarki-gid',
                'utm_source' => 'linkedin',
                'utm_medium' => 'social',
                'utm_campaign' => 'brand-awareness',
                'utm_term' => 'corporate gifts',
                'estimated_reach' => 1620,
                'actual_reach' => 1510,
                'impressions' => 2280,
                'clicks' => 52,
                'engagements' => 94,
                'published_at_days' => -10,
                'scheduled_at_days' => null,
                'keywords' => ['corporate gifts', 'gift'],
            ],
            [
                'slug' => 'linkedin-sustainable',
                'channel' => 'linkedin',
                'campaign' => 'brand-awareness',
                'audience' => 'eco-conscious',
                'status' => PublicationStatus::Published,
                'title' => ['en' => 'Sustainable gifting without the greenwash', 'ru' => 'Устойчивые подарки без гринвошинга'],
                'caption' => ['en' => 'What to ask suppliers before calling a gift sustainable.', 'ru' => 'Что спросить у поставщика, прежде чем называть подарок устойчивым.'],
                'media' => ['https://example.test/media/posts/linkedin-sustainable.jpg'],
                'link_url' => 'https://example.test/blog/en/sustainable-home',
                'article' => 'en:sustainable-home',
                'utm_source' => 'linkedin',
                'utm_medium' => 'social',
                'utm_campaign' => 'brand-awareness',
                'utm_term' => 'eco friendly',
                'estimated_reach' => 1440,
                'actual_reach' => 1390,
                'impressions' => 2050,
                'clicks' => 47,
                'engagements' => 83,
                'published_at_days' => -30,
                'scheduled_at_days' => null,
                'keywords' => ['eco friendly'],
            ],
            [
                'slug' => 'linkedin-2027-trends',
                'channel' => 'linkedin',
                'campaign' => 'brand-awareness',
                'audience' => 'b2b-partners',
                'status' => PublicationStatus::Scheduled,
                'title' => ['en' => 'Gifting trends to watch in 2027', 'ru' => 'Тренды подарков 2027'],
                'caption' => ['en' => 'Five shifts we expect in corporate gifting next year.', 'ru' => 'Пять изменений, которые ждём в корпоративных подарках.'],
                'media' => ['https://example.test/media/posts/linkedin-2027-trends.jpg'],
                'link_url' => 'https://example.test/blog/ru/chernovik-idei-2027',
                'article' => 'ru:chernovik-idei-2027',
                'utm_source' => 'linkedin',
                'utm_medium' => 'social',
                'utm_campaign' => 'brand-awareness',
                'utm_term' => 'gift',
                'estimated_reach' => 1800,
                'actual_reach' => 0,
                'impressions' => 0,
                'clicks' => 0,
                'engagements' => 0,
                'published_at_days' => null,
                'scheduled_at_days' => 7,
                'keywords' => ['gift'],
            ],
            [
                'slug' => 'x-launch-teaser',
                'channel' => 'x',
                'campaign' => 'winter-sale',
                'audience' => 'gift-shoppers',
                'status' => PublicationStatus::Published,
                'title' => ['en' => 'Winter sale starts today', 'ru' => 'Зимняя распродажа стартовала'],
                'caption' => ['en' => 'Gift sets and bundles are live.', 'ru' => 'Подарочные наборы уже доступны.'],
                'media' => [],
                'link_url' => 'https://example.test/catalog/gifts',
                'utm_source' => 'x',
                'utm_medium' => 'social',
                'utm_campaign' => 'winter-sale',
                'utm_term' => 'gift',
                'estimated_reach' => 960,
                'actual_reach' => 880,
                'impressions' => 1320,
                'clicks' => 26,
                'engagements' => 61,
                'published_at_days' => -15,
                'scheduled_at_days' => null,
                'keywords' => ['gift'],
            ],
            [
                'slug' => 'x-archive-school',
                'channel' => 'x',
                'campaign' => 'back-to-school',
                'audience' => 'winter-shoppers',
                'status' => PublicationStatus::Archived,
                'title' => ['en' => 'Back-to-school picks', 'ru' => 'Школьные наборы'],
                'caption' => ['en' => 'Archived campaign post.', 'ru' => 'Архивная публикация кампании.'],
                'media' => [],
                'link_url' => 'https://example.test/catalog/school',
                'utm_source' => 'x',
                'utm_medium' => 'social',
                'utm_campaign' => 'back-to-school',
                'utm_term' => 'набор для творчества',
                'estimated_reach' => 840,
                'actual_reach' => 790,
                'impressions' => 1100,
                'clicks' => 14,
                'engagements' => 32,
                'published_at_days' => -80,
                'scheduled_at_days' => null,
                'keywords' => ['набор для творчества'],
            ],
        ];
    }
}
