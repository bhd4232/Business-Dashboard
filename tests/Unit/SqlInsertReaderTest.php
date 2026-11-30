<?php

namespace Tests\Unit;

use App\Support\WordPressBackup\SqlInsertReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class SqlInsertReaderTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_it_reads_numbers_nulls_and_quoted_strings_of_the_wanted_table_only(): void
    {
        $path = $this->dump(<<<'SQL'
-- MySQL dump 10.13
DROP TABLE IF EXISTS `wp_options`;
INSERT INTO `wp_options` VALUES (1,'siteurl','https://old.example.test','yes');
INSERT INTO `wp_postmeta` VALUES (1,10,'_sku','FAN-1'),(2,10,'_price',NULL),(3,10,'_note','');
SQL);

        $rows = iterator_to_array(SqlInsertReader::rows($path, ['wp_postmeta']), false);

        $this->assertCount(3, $rows);
        $this->assertSame('wp_postmeta', $rows[0]['table']);
        $this->assertNull($rows[0]['columns']);
        $this->assertSame(['1', '10', '_sku', 'FAN-1'], $rows[0]['row']);
        $this->assertSame(['2', '10', '_price', null], $rows[1]['row']);
        $this->assertSame(['3', '10', '_note', ''], $rows[2]['row']);
    }

    public function test_it_understands_escapes_doubled_quotes_and_brackets_inside_strings(): void
    {
        $path = $this->dump(<<<'SQL'
INSERT INTO `wp_posts` VALUES (1,'It\'s a "fan" (v2), ok; done','line\nbreak\\slash','it''s'),(2,'a),(b','\0',_binary 'x');
SQL);

        $rows = iterator_to_array(SqlInsertReader::rows($path, ['wp_posts']), false);

        $this->assertSame(['1', "It's a \"fan\" (v2), ok; done", "line\nbreak\\slash", "it's"], $rows[0]['row']);
        $this->assertSame(['2', 'a),(b', "\0", 'x'], $rows[1]['row']);
    }

    public function test_it_reads_a_statement_spread_over_several_lines_and_strings_with_real_line_breaks(): void
    {
        $path = $this->dump("INSERT INTO `wp_postmeta` (`meta_id`, `post_id`, `meta_key`, `meta_value`) VALUES\n"
            ."(1,10,'_sku','A'),\n"
            ."(2,10,'_text','first\nsecond'),\n"
            ."(3,11,'_sku','B');\n"
            ."INSERT INTO `wp_postmeta` VALUES (4,12,'_sku','C');\n");

        $rows = iterator_to_array(SqlInsertReader::rows($path, ['wp_postmeta']), false);

        $this->assertCount(4, $rows);
        $this->assertSame(['meta_id', 'post_id', 'meta_key', 'meta_value'], $rows[0]['columns']);
        $this->assertSame(['2', '10', '_text', "first\nsecond"], $rows[1]['row']);
        $this->assertNull($rows[3]['columns']);
        $this->assertSame(['4', '12', '_sku', 'C'], $rows[3]['row']);
    }

    public function test_it_reads_a_gzip_dump_and_two_statements_on_one_line(): void
    {
        $path = $this->dump("INSERT INTO `wp_posts` VALUES (1,'a');INSERT INTO `wp_posts` VALUES (2,'b');\n", gzip: true);

        $rows = iterator_to_array(SqlInsertReader::rows($path, ['wp_posts']), false);

        $this->assertSame([['1', 'a'], ['2', 'b']], array_column($rows, 'row'));
    }

    public function test_a_missing_dump_is_an_error(): void
    {
        $this->expectException(RuntimeException::class);

        iterator_to_array(SqlInsertReader::rows('/nonexistent/dump.sql', ['wp_posts']));
    }

    private function dump(string $sql, bool $gzip = false): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sqlreader').($gzip ? '.sql.gz' : '.sql');
        $this->files[] = $path;
        file_put_contents($path, $gzip ? gzencode($sql) : $sql);

        return $path;
    }
}
