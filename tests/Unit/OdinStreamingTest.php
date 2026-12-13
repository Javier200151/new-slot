<?php
namespace Tests\Unit;

use App\Services\Odin\OdinRptFile;
use App\Services\Odin\OdinRptParser;
use PHPUnit\Framework\TestCase;

final class OdinStreamingTest extends TestCase
{
    public function test_spool_matches_legacy_canonical_hash_and_compares_compressed_and_plain_revisions(): void
    {
        $dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'odin-stream-'.bin2hex(random_bytes(6));mkdir($dir);
        $id='2026-12-11-21-36-31-500-1234-1';
        $plain="Mission name: Watchtower\nODIN START $id Altis 850 size=30720 launch_id=279cf0e3-03bf-4b5f-a660-581541b5bb0c\nODIN PLAYER $id [1,2,\"P\",\"G\",[1,2,3],[0,1,0],[]]\nODIN END $id 10 finished\n";
        $file=$dir.'/original.gz';file_put_contents($file,gzencode($plain));
        $stream=OdinRptFile::open($file);
        try {
            $parser=new OdinRptParser;$old=$parser->parse($plain)['sessions'][0];
            $result=$parser->parseStream($stream,'fallback',$id,1024*1048576,$dir);$new=$result['sessions'][0];$buffer=$new['buffer'];
            self::assertArrayNotHasKey('content',$new); self::assertSame($old['title'],$new['title']);
            self::assertSame(hash('sha256',$old['content']),$buffer->finish());
            self::assertSame($buffer->finish(),OdinRptFile::uploadHash($buffer->path(),1024*1048576));
            file_put_contents($dir.'/old.rpt',$old['content']); self::assertSame(0,$buffer->compare($dir.'/old.rpt'));
            file_put_contents($dir.'/old.rpt',substr($old['content'],0,10)); self::assertSame(1,$buffer->compare($dir.'/old.rpt'));
            file_put_contents($dir.'/old.rpt',$old['content'].'more'); self::assertSame(-1,$buffer->compare($dir.'/old.rpt'));
            file_put_contents($dir.'/old.rpt','different'); self::assertNull($buffer->compare($dir.'/old.rpt'));
            $spool=$buffer->path();unset($result,$new,$buffer);self::assertFileDoesNotExist($spool);
        } finally { fclose($stream); foreach(glob($dir.'/*') as $path){@unlink($path);} @rmdir($dir); }
    }
    public function test_strict_header_detects_conflicting_launch_tags(): void
    {
        $file=tempnam(sys_get_temp_dir(),'odin-start-');
        try {
            file_put_contents($file,"ODIN START 1-2 Altis 850 launch_id=aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa launch_id=bbbbbbbb-bbbb-4bbb-abbb-bbbbbbbbbbbb\n");
            self::assertTrue(OdinRptFile::sessionStart($file,'1-2')['launch_invalid']);
            $this->expectException(\DomainException::class);OdinRptFile::sessionStart($file,'3-4');
        } finally {unlink($file);}
    }
}
