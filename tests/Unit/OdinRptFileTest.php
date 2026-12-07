<?php

namespace Tests\Unit;

use App\Services\Odin\OdinRptFile;
use App\Services\Odin\OdinRptParser;
use PHPUnit\Framework\TestCase;

final class OdinRptFileTest extends TestCase
{
    public function test_original_gzip_transport_hashes_the_uncompressed_bytes_and_parses_the_session(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'odin');
        $plain = "ODIN START 1-2 Tanoa 850 size=15360\nODIN PLAYER 1-2 [1,2,\"P\",\"G\",[1,2,3],[0,1,0],[]]\nODIN END 1-2 2 finished\n";
        try {
            file_put_contents($path, $plain);
            self::assertSame(hash('sha256', $plain), OdinRptFile::uploadHash($path, 4096));
            file_put_contents($path, gzencode($plain));
            self::assertSame(hash('sha256', $plain), OdinRptFile::uploadHash($path, 4096));
            $stream = OdinRptFile::open($path);
            try { $result = (new OdinRptParser)->parseStream($stream, 'Título original', '1-2'); }
            finally { fclose($stream); }
            self::assertCount(1, $result['sessions']);
            self::assertSame('Título original', $result['sessions'][0]['title']);
            self::assertTrue($result['sessions'][0]['closed']);
            self::assertSame(0, $result['skipped']);
        } finally { unlink($path); }
    }

    public function test_gzip_limit_truncation_and_trailing_data_are_rejected(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'odin');
        $gzip = gzencode(str_repeat('a', 8192));
        try {
            foreach ([[$gzip, 4096], [substr($gzip, 0, -4), 16384], [$gzip.'trailing', 16384], [$gzip.$gzip, 32768]] as [$bytes, $limit]) {
                file_put_contents($path, $bytes);
                try { OdinRptFile::uploadHash($path, $limit); self::fail('El gzip debe rechazarse.'); }
                catch (\DomainException $error) { self::assertNotSame('', $error->getMessage()); }
            }
        } finally { unlink($path); }
    }

    public function test_filtered_server_rpt_cannot_contain_a_different_session(): void
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, "ODIN START 2-3 Tanoa 850 size=15360\n");
        rewind($stream);
        try {
            $this->expectException(\InvalidArgumentException::class);
            (new OdinRptParser)->parseStream($stream, 'Evento', '1-2');
        } finally { fclose($stream); }
    }
}
