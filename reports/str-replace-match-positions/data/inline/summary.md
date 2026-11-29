| call | master, cycles (GCC 15) | GCC 15 | GCC 15 passes | GCC 15 instructions | Clang 21 | Clang 21 passes | Clang 21 instructions |
|---|--:|--:|--:|--:|--:|--:|--:|
| 68 B English, one `{{name}}` | 238 | 0% | −2.5% … +1.7% | +1.0% | −1.0% | −37% … 0% | +2.0% |
| 4 KB English, one `{{name}}` | 465 | +3.5% | 0% … +7.2% | 0% | +2.0% | −4.8% … +7.6% | +0.9% |
| 4 KB of `a`, one `{{name}}` in the middle (example from #25851) | 472 | +5.2% | +3.7% … +8.4% | 0% | +1.1% | −2.2% … +3.2% | +0.9% |
| 1 KB English, 3 × `{{name}}` | 439 | −10% | −12% … −7.2% | −15% | −16% | −17% … −14% | −15% |
| 4 KB English, 10 × `{{name}}` | 1,157 | −20% | −22% … −18% | −26% | −25% | −26% … −21% | −26% |
| 4 KB English, 20 × `{{name}}` | 1,919 | −23% | −25% … −18% | −24% | −25% | −28% … −22% | −25% |
| 4 KB English, no match | 217 | +4.7% | +3.3% … +8.2% | +0.6% | +4.5% | −1.4% … +6.6% | +0.7% |
| 66 KB English, `\r\n` → `\n`, 1,092 matches | 89,622 | +0.8% | 0% … +1.8% | +1.2% | −2.4% | −4.5% … +1.7% | +2.7% |
| 64 KB, 6,553 adjacent `abcdefghij` → `x` (example from #25851) | 630,102 | +3.4% | +3.0% … +5.2% | +0.8% | −0.5% | −3.5% … +1.9% | +1.8% |
| 63 KB, `abcdefghij` → `x`, a gap after every 20 (example from #25851) | 1,026,755 | +2.0% | +0.8% … +2.6% | 0% | 0% | −0.6% … +0.9% | +1.1% |
| 4 KB Russian, `сервер` → `server`, 38 matches | 15,545 | −19% | −20% … −18% | −21% | −18% | −20% … −18% | −19% |
| 4 KB Chinese, `服务器` → `server`, 61 matches | 18,750 | −12% | −14% … −2.0% | −11% | −8.3% | −10% … −7.2% | −9.3% |
| 1 KB Japanese, `ユーザー` → `user`, 11 matches | 7,068 | −44% | −45% … −43% | −43% | −44% | −44% … −44% | −43% |
| 1 KB Spanish, `canción` → `cancion`, 13 matches | 1,471 | −31% | −33% … −29% | −33% | −36% | −39% … −32% | −33% |
| 1 KB text with emoji, `🚀` → `:rocket:`, 32 matches | 4,029 | −20% | −21% … −17% | −19% | −21% | −23% … −20% | −18% |
| 1 KB English, 3 searches in an array, 18 matches | 2,423 | −16% | −17% … −15% | −17% | −20% | −23% … −18% | −17% |
| 4 KB English, `{{name}}` → `[[NAME]]` (same length, code not changed) | 519 | −0.6% | −3.8% … +2.7% | 0% | 0% | −2.0% … +2.9% | +0.7% |
