<?php

declare(strict_types=1);

namespace Revolution\Voicevox\Talk;

use Closure;
use Generator;
use Illuminate\Contracts\Support\Responsable;
use Symfony\Component\HttpFoundation\Response;

/**
 * ストリーミング音声合成。
 *
 * 公式エンジンの`/streaming_synthesis`と同じく、先頭に総サイズ確定済みのWAVヘッダーを置き、
 * セグメントごとに合成したPCMを順に出力する。チャンクが要求されるまで音声合成は行われない。
 *
 * ストリームは一度だけ読み取れる。`chunks()`や`content()`で読み切った後に再度呼んでも、
 * ヘッダー以外は返らない。
 */
class TalkStream implements Responsable
{
    public const float FRAME_RATE = 93.75;

    /** 開始位置のフレーム数 */
    public readonly int $startFrame;

    /** 一度に合成するフレーム数 */
    public readonly int $segmentFrames;

    private readonly string $header;

    /**
     * @param  Closure(): ?string  $next  次のチャンクを返す。最初は44バイトのWAVヘッダーで、終端ではnull。
     * @param  float  $startOffset  音声の開始位置（秒）
     * @param  float  $segmentLength  一度に合成する音声の長さ（秒）
     */
    public function __construct(
        protected Closure $next,
        float $startOffset = 0.0,
        float $segmentLength = 0.3,
    ) {
        $this->startFrame = self::toFrame($startOffset);
        $this->segmentFrames = max(1, self::toFrame($segmentLength));
        $this->header = ($this->next)() ?? '';
    }

    /**
     * 秒をフレーム数に変換する。公式エンジンと同じ偶数丸め。
     */
    public static function toFrame(float $seconds): int
    {
        return (int) round($seconds * self::FRAME_RATE, 0, PHP_ROUND_HALF_EVEN);
    }

    /**
     * WAVヘッダーを含む全体のバイト数。
     */
    public function contentLength(): int
    {
        // RIFFチャンクサイズ（全体のバイト数 - 8）がヘッダーに書かれている。
        return unpack('V', substr($this->header, 4, 4))[1] + 8;
    }

    public function header(): string
    {
        return $this->header;
    }

    /**
     * WAVヘッダーに続いてPCMをセグメントごとに生成する。
     *
     * @return Generator<int, string>
     */
    public function chunks(): Generator
    {
        yield $this->header;

        while (($chunk = ($this->next)()) !== null) {
            yield $chunk;
        }
    }

    /**
     * ストリームせずにWAV全体をまとめて取得する。
     */
    public function content(): string
    {
        $content = '';

        foreach ($this->chunks() as $chunk) {
            $content .= $chunk;
        }

        return $content;
    }

    public function toResponse($request): Response
    {
        return response()->stream(function (): void {
            foreach ($this->chunks() as $chunk) {
                echo $chunk;
                flush();
            }
        }, 200, [
            'Content-Type' => 'audio/wav',
            'Content-Length' => (string) $this->contentLength(),
        ]);
    }
}
