| call | master, cycles (GCC 15) | GCC 15 | GCC 15 passes | GCC 15 instructions | GCC 15, master / PR | Clang 21 | Clang 21 passes | Clang 21 instructions | Clang 21, master / PR |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| 1 MB English text, `{{name}}` and `{{city}}`, no match | 2,773,045 | −98% | −98% … −98% | −99% | 63.2× | −98% | −98% … −98% | −99% | 50.4× |
| 250 KB English text, 3 placeholders, 3 matches | 688,481 | −96% | −96% … −96% | −99% | 23.9× | −95% | −95% … −95% | −98% | 19.0× |
