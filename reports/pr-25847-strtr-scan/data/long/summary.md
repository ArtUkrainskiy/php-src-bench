| call | master, cycles (GCC 15) | GCC 15 | GCC 15 passes | GCC 15 instructions | GCC 15, master / PR | Clang 21 | Clang 21 passes | Clang 21 instructions | Clang 21, master / PR |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| 1 MB English text, `{{name}}` and `{{city}}`, no match | 2,759,838 | −98% | −98% … −98% | −99% | 63.7× | −98% | −98% … −98% | −99% | 50.3× |
| 250 KB English text, 3 placeholders, 3 matches | 690,944 | −96% | −96% … −96% | −99% | 24.0× | −95% | −95% … −95% | −98% | 18.9× |
