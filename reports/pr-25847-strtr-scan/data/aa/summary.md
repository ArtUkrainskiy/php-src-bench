| call | master, cycles (GCC 15) | GCC 15 | GCC 15 passes | GCC 15 instructions | GCC 15, master / PR | Clang 21 | Clang 21 passes | Clang 21 instructions | Clang 21, master / PR |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| 1 MB English text, `{{name}}` and `{{city}}`, no match | 2,773,447 | −0.5% | −0.6% … 0% | 0% | 1.0× | 0% | −0.7% … +1.0% | 0% | 1.0× |
| 250 KB English text, 3 placeholders, 3 matches | 695,006 | 0% | 0% … +1.2% | 0% | 1.0× | 0% | 0% … +0.8% | 0% | 1.0× |
| 10 KB English, 20 words | 319,344 | 0% | −0.5% … 0% | 0% | 1.0× | 0% | −2.4% … +1.3% | 0% | 1.0× |
| 19 B, `&<>"` → entities | 660 | 0% | −3.8% … +4.2% | 0% | 1.0× | −1.4% | −3.6% … +1.2% | 0% | 1.0× |
| 1 KB English, `&<>"` → entities, 1 in 4 spaces replaced | 5,747 | 0% | −1.8% … +1.1% | 0% | 1.0× | 0% | −2.8% … +2.1% | 0% | 1.0× |
| 1 KB of `<a>&"` repeated, `&<>"` → entities | 44,926 | +1.0% | 0% … +8.9% | 0% | 1.0× | +3.7% | 0% … +8.5% | 0% | 1.0× |
| 1 KB English, 3 words, 2 first bytes | 9,939 | 0% | −1.3% … +0.6% | 0% | 1.0× | 0% | −1.0% … +1.1% | 0% | 1.0× |
| 1 KB English, 2 words, 1 first byte | 5,326 | 0% | −0.7% … 0% | 0% | 1.0× | 0% | 0% … +1.6% | 0% | 1.0× |
| 1 KB English, 6 words, 6 first bytes | 18,907 | 0% | 0% … +2.0% | 0% | 1.0× | −1.0% | −1.5% … +0.6% | 0% | 1.0× |
| 64 B English, 6 words | 1,642 | 0% | 0% … +1.0% | 0% | 1.0× | 0% | 0% … +1.8% | 0% | 1.0× |
| 64 B English, 2 words | 872 | 0% | −1.6% … +1.1% | 0% | 1.0× | 0% | −0.6% … +1.4% | 0% | 1.0× |
| 1 KB Russian, transliteration | 30,511 | 0% | −2.6% … 0% | 0% | 1.0× | −2.4% | −4.8% … +9.9% | 0% | 1.0× |
| 1 KB English, Cyrillic transliteration table | 3,090 | 0% | −1.4% … 0% | 0% | 1.0× | 0% | −1.0% … +1.2% | 0% | 1.0× |
| 64 B Russian, transliteration (`D0`/`D1`) | 2,276 | 0% | −0.6% … 0% | 0% | 1.0× | −1.5% | −3.2% … −0.8% | 0% | 1.0× |
| 1 KB Spanish, 6 accented letters (all `C3`) | 9,910 | 0% | 0% … 0% | 0% | 1.0× | 0% | −4.2% … +8.5% | 0% | 1.0× |
| 1 KB Chinese, 2 Chinese words | 9,117 | −0.5% | −1.3% … +1.4% | 0% | 1.0× | 0% | −2.3% … +1.3% | 0% | 1.0× |
| 1 KB Japanese, 2 katakana words (all `E3`) | 7,548 | 0% | −1.2% … +0.7% | 0% | 1.0× | 0% | −0.6% … 0% | 0% | 1.0× |
| 1 KB Korean, 2 Korean words | 10,783 | 0% | −1.1% … 0% | 0% | 1.0× | +1.4% | −0.9% … +4.1% | 0% | 1.0× |
| 1 KB text with emoji, 3 emoji keys | 8,211 | 0% | 0% … +0.7% | 0% | 1.0× | −1.3% | −2.5% … +2.9% | 0% | 1.0× |
| 10 KB English, a 300-byte key and `error` | 1,916,451 | 0% | 0% … 0% | 0% | 1.0× | 0% | 0% … 0% | 0% | 1.0× |
| 64 KB Russian, transliteration | 2,236,606 | 0% | 0% … 0% | 0% | 1.0× | +1.0% | −0.9% … +2.5% | 0% | 1.0× |
| 64 KB Japanese, 17 kana (all `E3`) | 1,250,736 | 0% | 0% … 0% | 0% | 1.0× | 0% | −2.7% … +3.5% | 0% | 1.0× |
| 64 KB English, `&<>"'` → entities | 444,782 | 0% | −1.2% … 0% | 0% | 1.0× | −0.5% | −2.2% … +0.6% | 0% | 1.0× |
| 1 MB English, 6 keys with 6 first bytes, no match | 2,763,506 | 0% | −1.4% … +0.9% | 0% | 1.0× | 0% | −1.0% … +0.8% | 0% | 1.0× |
