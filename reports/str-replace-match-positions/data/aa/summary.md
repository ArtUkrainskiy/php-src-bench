| call | master, cycles (GCC 15) | GCC 15 | GCC 15 passes | GCC 15 instructions | Clang 21 | Clang 21 passes | Clang 21 instructions |
|---|--:|--:|--:|--:|--:|--:|--:|
| 68 B English, one `{{name}}` | 238 | 0% | −2.0% … +1.4% | 0% | 0% | −1.9% … +4.8% | 0% |
| 4 KB English, one `{{name}}` | 476 | −1.0% | −5.6% … +7.5% | 0% | 0% | −3.6% … +9.7% | 0% |
| 4 KB of `a`, one `{{name}}` in the middle (example from #25851) | 474 | 0% | −21% … +4.6% | 0% | −0.6% | −12% … +4.5% | 0% |
| 77 B English, two `{{name}}` | 318 | 0% | −1.3% … +2.3% | 0% | 0% | −2.7% … +2.5% | 0% |
| 1 KB English, 3 × `{{name}}` | 438 | 0% | −6.2% … +9.7% | 0% | −0.5% | −5.7% … +13% | 0% |
| 4 KB English, 10 × `{{name}}` | 1,156 | 0% | −2.1% … +5.7% | 0% | +0.7% | −4.3% … +4.1% | 0% |
| 4 KB English, 20 × `{{name}}` | 1,914 | 0% | −3.8% … +3.0% | 0% | −0.6% | −3.3% … +3.6% | 0% |
| 4 KB English, 32 × `{{name}}` | 2,874 | 0% | −1.6% … +4.4% | 0% | 0% | −3.3% … +3.9% | 0% |
| 4 KB English, no match | 216 | 0% | −9.8% … +1.3% | 0% | 0% | −0.8% … +1.3% | 0% |
| 66 KB English, `\r\n` → `\n`, 1,092 matches | 89,565 | 0% | 0% … 0% | 0% | 0% | −3.2% … +3.0% | 0% |
| 70 KB English, `--` → `&mdash;`, 1,638 matches | 125,794 | 0% | 0% … 0% | 0% | 0% | −2.3% … +3.5% | 0% |
| 64 KB, 6,553 adjacent `abcdefghij` → `x` (example from #25851) | 629,416 | 0% | 0% … +5.2% | 0% | 0% | −2.8% … +2.2% | 0% |
| 63 KB, `abcdefghij` → `x`, a gap after every 20 (example from #25851) | 1,026,820 | 0% | 0% … 0% | 0% | 0% | −1.2% … +0.7% | 0% |
| 4 KB Russian, `сервер` → `server`, 38 matches | 15,538 | 0% | −1.0% … +2.7% | 0% | 0% | −1.4% … +1.5% | 0% |
| 4 KB Chinese, `服务器` → `server`, 61 matches | 18,744 | 0% | −0.9% … +6.4% | 0% | 0% | −2.9% … +11% | 0% |
| 1 KB Japanese, `ユーザー` → `user`, 11 matches | 7,105 | 0% | −4.5% … +0.8% | 0% | 0% | −1.1% … +1.2% | 0% |
| 1 KB Spanish, `canción` → `cancion`, 13 matches | 1,459 | 0% | −1.7% … +1.4% | 0% | 0% | −4.6% … +3.0% | 0% |
| 1 KB text with emoji, `🚀` → `:rocket:`, 32 matches | 4,042 | 0% | −2.8% … +4.4% | 0% | −1.7% | −3.2% … +2.8% | 0% |
| 1 KB English, 3 searches in an array, 18 matches | 2,446 | 0% | −2.0% … +2.7% | 0% | 0% | −5.9% … +5.1% | 0% |
| 4 KB English, `{{name}}` → `[[NAME]]` (same length, code not changed) | 519 | 0% | −3.8% … +13% | 0% | −0.6% | −11% … +1.9% | 0% |
