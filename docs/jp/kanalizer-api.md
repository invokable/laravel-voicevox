# Kanalizer API

Laravel Rustで作った公式のkanalizerを使ったWeb API。

https://github.com/invokable/kanalizer-api

PHPからAPIを呼び出して変換できます。

```php
use Illuminate\Support\Facades\Http;

$response = Http::baseUrl(config('voicevox.kanalizer.url'))
                ->withToken(config('voicevox.kanalizer.token'))
                ->post('/api/kanalizer', [
                    'text' => 'kanalizerで英語をカタカナに変換するのだ',
                ]);

$text = $response->json('text');
// カナライザーで英語をカタカナに変換するのだ
```

- 英字混じりの文章をそのまま渡せます。1000文字まで。
- 英字が含まれてなくても元の文章がそのまま返るので呼び出し側で英字の有無を判定せず毎回呼び出しても正常に動作します。
- `enable_katakana_english`を指定した時の自動変換は今まで通り行わないので事前に変換してください。

https://kanalizer.invokable.net/ はAPIトークンによる認証が必要なので使う場合は自分でデプロイして使用してください。Webルート側は誰でも変換を試せます。
