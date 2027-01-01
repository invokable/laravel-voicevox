<?php

declare(strict_types=1);

use Revolution\Voicevox\Talk\TalkStream;

/**
 * ネイティブストリームの代わりに、WAVヘッダーとPCMチャンクを順に返すTalkStreamを作る。
 *
 * @param  array<int, string>  $pcmChunks
 */
function talkStream(
    array $pcmChunks = [],
    float $startOffset = 0.0,
    float $segmentLength = 0.3,
    int $samplingRate = 24000,
    bool $stereo = false,
): TalkStream {
    $pcmLength = array_sum(array_map('strlen', $pcmChunks));
    $channels = $stereo ? 2 : 1;
    $header = pack(
        'a4Va4a4VvvVVvva4V',
        'RIFF',
        $pcmLength + 36,
        'WAVE',
        'fmt ',
        16,
        1,
        $channels,
        $samplingRate,
        $samplingRate * 2 * $channels,
        2 * $channels,
        16,
        'data',
        $pcmLength,
    );

    $chunks = [$header, ...$pcmChunks];

    return new TalkStream(
        next: function () use (&$chunks): ?string {
            return array_shift($chunks);
        },
        startOffset: $startOffset,
        segmentLength: $segmentLength,
    );
}

test('toFrame rounds half to even like the official engine', function () {
    expect(TalkStream::toFrame(0.0))->toBe(0);
    expect(TalkStream::toFrame(0.3))->toBe(28);
    expect(TalkStream::toFrame(1.0))->toBe(94);
    expect(TalkStream::toFrame(0.04))->toBe(4);
    expect(TalkStream::toFrame(0.016))->toBe(2);
    expect(TalkStream::toFrame(0.008))->toBe(1);
    expect(TalkStream::toFrame(2 / 93.75))->toBe(2);
    expect(TalkStream::toFrame(0.5 / 93.75))->toBe(0);
    expect(TalkStream::toFrame(1.5 / 93.75))->toBe(2);
    expect(TalkStream::toFrame(2.5 / 93.75))->toBe(2);
});

test('header and content length come from the first chunk', function () {
    $stream = talkStream(pcmChunks: [str_repeat("\x01", 5120)]);

    $header = $stream->header();

    expect(strlen($header))->toBe(44);
    expect(substr($header, 0, 4))->toBe('RIFF');
    expect($stream->contentLength())->toBe(44 + 5120);
});

test('chunks yield the header followed by pcm chunks', function () {
    $stream = talkStream(pcmChunks: ['aaaa', 'bb'], startOffset: 0.3, segmentLength: 0.5);

    expect($stream->startFrame)->toBe(28);
    expect($stream->segmentFrames)->toBe(47);

    $chunks = iterator_to_array($stream->chunks(), false);

    expect($chunks)->toHaveCount(3);
    expect(strlen($chunks[0]))->toBe(44);
    expect($chunks[1])->toBe('aaaa');
    expect($chunks[2])->toBe('bb');
});

test('content length matches the streamed body', function () {
    $stream = talkStream(pcmChunks: [str_repeat("\x01", 1000), str_repeat("\x02", 500)]);

    expect(strlen($stream->content()))->toBe($stream->contentLength());
});

test('stream can be read only once', function () {
    $stream = talkStream(pcmChunks: ['aaaa']);

    expect(strlen($stream->content()))->toBe(48);
    expect($stream->content())->toBe($stream->header());
});

test('toResponse streams the wav with content length', function () {
    $stream = talkStream(pcmChunks: [str_repeat("\x01", 5120)]);

    $response = $stream->toResponse(request());

    ob_start();
    $response->sendContent();
    $body = ob_get_clean();

    expect($response->headers->get('Content-Type'))->toBe('audio/wav');
    expect($response->headers->get('Content-Length'))->toBe((string) $stream->contentLength());
    expect(strlen($body))->toBe($stream->contentLength());
    expect(substr($body, 0, 44))->toBe($stream->header());
});
