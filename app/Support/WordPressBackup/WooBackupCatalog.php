<?php

namespace App\Support\WordPressBackup;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * The products of an old WooCommerce site and the picture files each one used,
 * read from the site's database dump (a WordPress backup), for when the site
 * itself is no longer online.
 *
 * WordPress keeps a product's pictures in `postmeta`: `_thumbnail_id` is the
 * main picture, `_product_image_gallery` the other ones (comma separated
 * attachment ids), and each attachment's `_wp_attached_file` is the file's
 * place inside `wp-content/uploads`. The picture list of a product is
 * main first, then the gallery: the same order the WooCommerce REST API
 * returned in `images`, which is what the ERP importer saved from.
 */
final class WooBackupCatalog
{
    private const POSTS_COLUMNS = [
        'ID', 'post_author', 'post_date', 'post_date_gmt', 'post_content', 'post_title', 'post_excerpt',
        'post_status', 'comment_status', 'ping_status', 'post_password', 'post_name', 'to_ping', 'pinged',
        'post_modified', 'post_modified_gmt', 'post_content_filtered', 'post_parent', 'guid', 'menu_order',
        'post_type', 'post_mime_type', 'comment_count',
    ];

    private const POSTMETA_COLUMNS = ['meta_id', 'post_id', 'meta_key', 'meta_value'];

    private const META_KEYS = ['_sku', '_thumbnail_id', '_product_image_gallery', '_wp_attached_file'];

    private const IGNORED_STATUSES = ['trash', 'auto-draft'];

    /** @var array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>}|null */
    private ?array $index = null;

    /**
     * @param  list<array{id: int, slug: string, sku: string, title: string, images: list<string>, variations: list<array{id: int, sku: string, image: ?string}>}>  $products
     */
    private function __construct(private array $products) {}

    /** @return list<array{id: int, slug: string, sku: string, title: string, images: list<string>, variations: list<array{id: int, sku: string, image: ?string}>}> */
    public function products(): array
    {
        return $this->products;
    }

    public static function fromDump(string $sqlPath, string $prefix = 'wp_'): self
    {
        $postsTable = $prefix.'posts';
        $metaTable = $prefix.'postmeta';

        /** @var array<int, array{type: string, parent: int, slug: string, title: string}> $posts */
        $posts = [];
        /** @var array<int, array<string, string>> $meta */
        $meta = [];
        $sawPosts = false;

        foreach (SqlInsertReader::rows($sqlPath, [$postsTable, $metaTable]) as $item) {
            if ($item['table'] === $postsTable) {
                $sawPosts = true;
                $post = self::named($item['columns'] ?? self::POSTS_COLUMNS, $item['row']);
                $type = (string) ($post['post_type'] ?? '');

                if (! in_array($type, ['product', 'product_variation', 'attachment'], true)
                    || in_array((string) ($post['post_status'] ?? ''), self::IGNORED_STATUSES, true)) {
                    continue;
                }

                $posts[(int) $post['ID']] = [
                    'type' => $type,
                    'parent' => (int) ($post['post_parent'] ?? 0),
                    'slug' => (string) ($post['post_name'] ?? ''),
                    'title' => (string) ($post['post_title'] ?? ''),
                ];

                continue;
            }

            $row = self::named($item['columns'] ?? self::POSTMETA_COLUMNS, $item['row']);
            $key = (string) ($row['meta_key'] ?? '');

            if (in_array($key, self::META_KEYS, true) && isset($row['post_id'])) {
                $meta[(int) $row['post_id']][$key] = (string) ($row['meta_value'] ?? '');
            }
        }

        if (! $sawPosts) {
            throw new RuntimeException("The dump has no [{$postsTable}] table. Check the table prefix (--prefix) and that this is the site's full database dump.");
        }

        $file = function (int $attachmentId) use ($posts, $meta): ?string {
            if (($posts[$attachmentId]['type'] ?? null) !== 'attachment') {
                return null;
            }

            $path = trim((string) ($meta[$attachmentId]['_wp_attached_file'] ?? ''));

            return $path === '' ? null : $path;
        };

        $variations = [];

        foreach ($posts as $id => $post) {
            if ($post['type'] === 'product_variation') {
                $variations[$post['parent']][] = [
                    'id' => $id,
                    'sku' => trim((string) ($meta[$id]['_sku'] ?? '')),
                    'image' => $file((int) ($meta[$id]['_thumbnail_id'] ?? 0)),
                ];
            }
        }

        $products = [];

        foreach ($posts as $id => $post) {
            if ($post['type'] !== 'product') {
                continue;
            }

            $ids = [(int) ($meta[$id]['_thumbnail_id'] ?? 0)];

            foreach (explode(',', (string) ($meta[$id]['_product_image_gallery'] ?? '')) as $galleryId) {
                $ids[] = (int) trim($galleryId);
            }

            $images = [];

            foreach ($ids as $attachmentId) {
                $path = $attachmentId > 0 ? $file($attachmentId) : null;

                if ($path !== null && ! in_array($path, $images, true)) {
                    $images[] = $path;
                }
            }

            $products[] = [
                'id' => $id,
                'slug' => $post['slug'],
                'sku' => trim((string) ($meta[$id]['_sku'] ?? '')),
                'title' => $post['title'],
                'images' => $images,
                'variations' => $variations[$id] ?? [],
            ];
        }

        return new self($products);
    }

    /**
     * The old site's product for an ERP product: SKU first, then slug, the
     * order the WooCommerce importer matched in (it slugifies the API slug
     * the same way before saving it).
     *
     * @return array{id: int, slug: string, sku: string, title: string, images: list<string>, variations: list<array{id: int, sku: string, image: ?string}>}|null
     */
    public function match(string $sku, string $slug): ?array
    {
        if ($this->index === null) {
            $bySku = [];
            $bySlug = [];

            foreach ($this->products as $product) {
                if ($product['sku'] !== '') {
                    $bySku[mb_strtolower($product['sku'])] ??= $product;
                }

                foreach (array_unique([$product['slug'], Str::slug($product['slug'])]) as $candidate) {
                    if ($candidate !== '') {
                        $bySlug[$candidate] ??= $product;
                    }
                }
            }

            $this->index = [$bySku, $bySlug];
        }

        [$bySku, $bySlug] = $this->index;

        return ($sku !== '' ? ($bySku[mb_strtolower($sku)] ?? null) : null) ?? ($bySlug[$slug] ?? null);
    }

    /**
     * @param  list<string>  $columns
     * @param  list<?string>  $row
     * @return array<string, ?string>
     */
    private static function named(array $columns, array $row): array
    {
        $named = [];

        foreach ($columns as $index => $column) {
            $named[$column] = $row[$index] ?? null;
        }

        return $named;
    }
}
