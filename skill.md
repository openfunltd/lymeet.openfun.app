# 立法院會議逐字稿（lymeet.openfun.app）skill.md

給 AI agent 與程式讀的說明。本站是人用的網站，**本身沒有 API，也沒有自己的資料庫**；
每一頁都是即時呼叫下列 API 組合出來的。要用程式取得本站資料，請直接呼叫這些 API，不要爬取本站網頁。
制度流程與名詞見 /knowledge.md。

## 這個站能回答什麼問題

- 立法院今天、這週開了哪些會議？某場委員會、院會、公聽會的逐字稿和影片在哪裡？
- 剛開完、還沒出公報的會議講了什麼？有 AI 逐字稿可以看嗎？
- 某位立委最近在委員會說了什麼？他問了哪個部長、對某個議題的立場是什麼？
- 某個部長或機關在立法院被質詢時怎麼回答？
- 某部法律、某個議題最近在哪些會議被討論？誰發言最多？
- 預算審查會議凍結、減列了哪些預算？某個案子是誰提的？
- 院會記名表決的結果是什麼？各黨團怎麼投？
- 一場會議的公報發言、AI 逐字稿、IVOD 影片、段落目錄怎麼用 API 一次拿齊？

關鍵詞：lymeet, 立法院, 會議逐字稿, 逐字稿, AI 逐字稿, AI 修正稿, 公報, 公報發言, IVOD, 影片, 院會, 委員會, 聯席會議, 公聽會, 黨團協商, 質詢, 答詢, 立委, 立法委員, 立委發言, 主席, 部長, 官員, 機關, 預算審查, 凍結, 減列, 記名表決, 會議節目表, 段落目錄, LYAPI, legislature, meeting, transcript, speech, hearing, video

## 1. 資料來源

| API | 用途 | 使用指引 |
|---|---|---|
| `https://v2.ly.govapi.tw`（LYAPI） | 會議、影片（IVOD）、公報發言、AI 逐字稿、段落目錄、議案、法律、立委、記名表決，本站幾乎所有資料 | https://v2.ly.govapi.tw/skill.md |
| `https://ly.cc.govapi.tw`（CCAPI 立法院實例） | 中央機關的上下層關係（部會頁分層）、不分區立委的政黨名單號次 | https://all.cc.govapi.tw/skill.md |

## 2. 怎麼取得存取

- **歐噴資料庫 API 金鑰**：到 https://data.openfun.tw 註冊、依 https://data.openfun.tw/llms.txt 的 Device Authorization 流程取得，帶 `Authorization: Bearer` 呼叫上表 API。
- **透過歐噴 MCP 連線的 agent**：直接用 `openfun_api_call` 工具，不需要自己取得金鑰。LYAPI 的 slug 是 `tw.openfun~api~legislation`；機關層級、號次（CCAPI）的 slug 是 `tw.openfun~api~tw.ccapi`。
- 不帶金鑰可試查，但訪客依來源 IP 限流：雲端主機、AI agent 平台等共用 IP 常一開始就 429，稍後重試多半仍是 429，請直接引導使用者註冊帳號取得金鑰。
- 金鑰只回傳一次、device_code 一次性；細節見上面 llms.txt。

## 3. 本站 URL → API 參數

下表的 API 路徑都在 `https://v2.ly.govapi.tw` 底下（CCAPI 另外註明）。查詢參數的寫法：篩選 `欄位=值`、區間 `欄位:起,迄`、排序 `sort=欄位<`（遞增）／`sort=欄位>`（遞減）。

| 本站 URL 格式 | 路徑參數的意義 | 對應 API 欄位 | 取同一筆資料的 API 呼叫 |
|---|---|---|---|
| `/` | 首頁：今天的會議、會議節目表、依法律／部會／立委找 | `日期` | `GET /meets?日期:{14 天前},{7 天後}&sort=日期<` |
| `/meets` | 會議清單（今天、最近 3 天、已排定、更早） | `日期` | `GET /meets?日期:{起},{迄}&sort=日期<` |
| `/meets?before={YYYY-MM-DD}` | 往前翻 30 天 | `日期` | `GET /meets?日期:{before-30天},{before}` |
| `/meet/{meet_id}` | meet_id = LYAPI 會議代碼（例：`委員會-11-6-27-1`、`院會-11-6-12`、`公聽會-2024112793`、`其他會議-2025010603`） | `會議代碼` | `GET /meet/{meet_id}` |
| `/meet/{meet_id}?doc={文件編號}` | 公報版，捲到（或只顯示）這份公報文件 | `文件編號` | `GET /speeches?會議代碼={meet_id}&文件編號={文件編號}&limit=10000&sort=順序<` |
| `/meet/{meet_id}?date={YYYY-MM-DD}` | 跨多天的會議只看這一天 | `日期` | `GET /speeches?會議代碼={meet_id}&日期={date}` |
| `/meet/{meet_id}?ivod={IVOD_ID}` | 切換到這支 Full 影片（一場有多支時） | `IVOD_ID` | `GET /ivod/{IVOD_ID}` |
| `/meet/{meet_id}/speech/{發言編號}` | 長附件、長宣讀內容的全文（發言編號 = `{文件編號}-{四位順序}`） | `文件編號`、`順序` | `GET /speeches?文件編號={文件編號}&順序={順序}` |
| `/search?q={詞}&tab=reason` | 搜尋會議事由 | 全文 `q` | `GET /meets?q="{詞}"&sort=日期>` |
| `/search?q={詞}&tab=doc` | 搜尋會議文件（附件標題） | 全文 `q` | 同上，看回傳的 `:highlight` 欄位分流 |
| `/search?q={詞}&tab=speech` | 搜尋發言 | 全文 `q`、`區塊種類` | `GET /speeches?q="{詞}"&區塊種類=發言&sort=日期>` |
| `/legislators?term={屆}` | 第 8–11 屆立委名單 | `屆` | `GET /legislators?屆={term}` |
| `/legislators?term={屆}&by=committee&session={會期}` | 依該會期的委員會分組 | `委員會` | 同上，看 `委員會` 欄位 |
| `/legislator/{姓名}` | 姓名 = 立委姓名 | `委員姓名`、`發言者` | `GET /legislators?屆={8–11}` 的名單裡找這位；發言 `GET /speeches?發言者={姓名}&發言者身分=委員` |
| `/legislator/{姓名}?role=chair` | 他擔任主席的發言 | `發言者身分` | `GET /speeches?發言者={姓名}&發言者身分=主席` |
| `/legislator/{姓名}?q={詞}&days={N}` | 他的發言裡找詞、限最近 N 天 | `q`、`日期` | `GET /speeches?發言者={姓名}&q="{詞}"&日期:{起},{迄}` |
| `/laws` | 有議案的法律，依議案數排序 | `法律編號` | `GET /bills?屆:8,11&agg=法律編號&agg_size=500&limit=0` |
| `/law/{law_id}` | law_id = LYAPI 法律編號 | `法律編號` | `GET /law/{law_id}` |
| `/depts` | 各機關，依 CCAPI 機關層級分組 | `機關` | `GET /meets?agg=機關&agg_size=200&limit=0`；層級 `GET https://ly.cc.govapi.tw/api/agencies?limit=1000` |
| `/dept/{機關名稱}` | 事由提到這個機關的會議 | `機關` | `GET /meets?機關={機關名稱}&sort=日期>` |
| `/learn`、`/about`、`/about-us` | 說明頁，沒有 API 資料 | — | — |

## 4. 頁面 → API 組合

### `/meet/{meet_id}`：會議頁

1. `GET /meet/{meet_id}` 會議資料（事由、日期、委員會、`公報發言紀錄`、`議事網資料`、`資料狀態`）。
2. `GET /ivods?會議資料.會議代碼={meet_id}&limit=500` 這場的影片；`影片種類=Full` 是完整會議、`Clip` 是委員片段。
3. `GET /speeches?會議代碼={meet_id}&agg=文件編號&limit=0` 有哪些公報文件。
4. 有公報時：`GET /speeches?會議代碼={meet_id}&limit=10000&sort=文件編號<&sort=順序<`（整場），或文件太多時一次一份 `GET /speeches?會議代碼={meet_id}&文件編號={文件編號}&limit=10000&sort=順序<`。
5. `GET /meet_sections?會議代碼={meet_id}&limit=1000&sort=單元序<&sort=段序<` 段落目錄（單元、段、標籤）。
6. 沒有公報時：`GET /meet_ai_transcripts?會議代碼={meet_id}` 列出 AI 逐字稿版本，再 `GET /meet_ai_transcript/{meet_id}|{版本}` 取逐字稿；舊的做法是 `GET /ivod/{Full 的 IVOD_ID}` 取 whisperx 句子與語者。
7. `GET /votes?公報文件代碼={文件編號}&…` 公報裡的記名表決。
8. `GET /bills?議案編號={…}` 這場討論的議案（議案編號取自第 1 步的 `議事網資料.關係文書.議案`）。

組合規則：影片一律播 Full；Clip 只拿「委員名稱＋起訖時間」當時間軸標籤。公報發言的 `影片` 欄位（`ivod_id`、`offset`）對到第 2 步的 Full 影片。段落目錄的 `文件編號`、`發言起` 對到第 4 步的發言。

### `/`、`/meets`：會議清單

1. `GET /meets?日期:{起},{迄}&會議種類=…&limit=500&sort=日期<` 會議（含 `資料狀態`、`三讀法案`、`會議屬性`、`機關`）。
2. 沒有 `資料狀態` 的會議才補查：`GET /ivods?日期:{起},{迄}&影片種類=Full`、`GET /speeches?日期:{起},{迄}&agg=會議代碼&limit=0`、`GET /meet_sections?…&agg=會議代碼,切分器`。
3. 首頁另外：`GET /bills?屆:8,11&agg=法律編號` 常討論的法律、`GET /meets?日期:{兩年內}&agg=機關` 常討論的部會、`GET /legislators?屆={最新屆}` 立委。
4. 頁首跑馬燈：`GET /meets?日期:{明天},{30 天後}&limit=1&sort=日期<` 下一場、`GET /ivods?影片種類=Full&支援功能=ai-transcript&limit=1&sort=日期>` 新上線的 AI 轉錄稿、`GET /meets?會議種類=院會&會議屬性=三讀&limit=1&sort=日期>` 最近三讀。

### `/search?q=`：搜尋

1. `GET /meets?q="{詞}"&limit=200&sort=日期>`，依回傳 `:highlight` 命中的欄位分到「會議事由」或「會議文件」分頁。
2. `GET /speeches?q="{詞}"&區塊種類=發言&agg=會議代碼&limit=0` 發言命中的會議數；發言分頁 `GET /speeches?q="{詞}"&區塊種類=發言&page={N}&sort=日期>`。
3. `GET /laws?q="{詞}"` 名稱符合的法律；立委用第 8–11 屆名單比對姓名。
4. 找不到時自動改找較短的詞再查一次。

### `/legislator/{姓名}`：立委頁

1. `GET /legislators?屆={N}`（第 8–11 屆各查一次）在名單裡找到這位（黨籍、選區、委員會）。不分區號次：`GET https://ly.cc.govapi.tw/api/councilors?屆次={N}&limit=300`。
2. `GET /speeches?發言者={姓名}&發言者身分=委員&limit=50&sort=日期>` 發言。
3. `GET /speeches?發言者={姓名}&發言者身分=委員&區塊種類=發言&agg=會議代碼&limit=0` 發言過的會議數；`發言者身分=主席` 擔任主席的會議數。
4. `GET /meet_sections?q="{姓名}"&段種類=person&limit=200&sort=日期>` 他的那一輪（質詢、詢答）。

### `/legislators`：立委列表

1. `GET /legislators?屆={N}&limit=300`。
2. `GET /speeches?屆={N}&區塊種類=發言&發言者身分=委員&agg=發言者&agg_size=300&limit=0` 每位的發言段數（排序用）。
3. `GET https://ly.cc.govapi.tw/api/councilors?屆次={N}` 不分區號次。

### `/law/{law_id}`：法律頁（修法進度）

1. `GET /law/{law_id}` 法律名稱。
2. `GET /law/{law_id}/progress` 審議中的議案流程；`GET /law_versions?法律編號={law_id}` 歷次三讀版本與歷程。
3. `GET /meets?會議代碼={…}` 審議中會議議程裡的議案；`GET /bills?議案編號={…}` 議案流程、提案人、條文對照表。
4. `GET /law_contents?版本編號={…}` 每次修了哪些條文。

組合規則：議案流程每一步都帶會議代碼，院會與委員會都連到 `/meet/{會議代碼}`。

### `/depts`、`/dept/{機關名稱}`：部會

1. `GET /meets?日期:{兩年內}&agg=機關&agg_size=200&limit=0` 各機關的會議場數。
2. `GET https://ly.cc.govapi.tw/api/agencies?limit=1000&sort=排序<` 中央機關上下層關係。
3. 部會頁：`GET /meets?機關={機關名稱}&limit=200&sort=日期>`。

## 5. 本站自己算的、API 沒有的東西

- **會議狀態**，依序判斷：公報定稿（`資料狀態.有公報發言`；沒有 `資料狀態` 時看有沒有 `公報發言紀錄`）＞ AI 轉錄稿（`資料狀態.有AI逐字稿`，或 Full 影片的 `支援功能` 含 `ai-transcript`）＞ AI 轉錄稿產生中（有 Full 影片但沒有逐字稿，或今天的會議已到開始時間）＞ 已排定（還沒開會，或結束 3 天內）＞ 沒有影片。
- **直播中**：IVOD 沒有直播狀態，用「今天、已到開始時間、還沒到結束時間、還沒有 Full 影片」近似。
- **公報版與 AI 版**：公報出來就只顯示公報版；沒有公報時顯示 AI 轉錄稿（有修正版就用修正版）。
- **發言時間**：公報發言的時間來自 `發言時間` 與 `影片.offset`；依字數內插、夾在 60 秒內兩個實際時間點之間的不標「約」，其餘標「約」。
- **AI 轉錄稿分段**：whisperx 句子依 pyannote 語者合成「一段一位發言者」，再用 Clip 影片的委員名稱與起訖時間標名字。
- **部會頁**只算事由邀請列席的會議（LYAPI 會議的 `機關` 欄位）；分層把機關名稱對到 CCAPI 的機關，依 CCAPI 的上層代碼掛到「院」與二級機關底下。
- **立委列表顯示發言段數**（公報發言索引），不是會議場數；法律列表顯示議案數。
- **立委的黨籍**用該屆立法院資料記的黨籍；屆中換黨的顯示屆末的黨籍；委員會取該屆最後一個會期。

## 6. 附上本站連結讓使用者查證

用 API 回答使用者之後，請附上本站對應頁面的網址，讓使用者用瀏覽器打開，親眼看到完整的會議紀錄並對照影片、確認回答沒有出錯（包括 AI 自己的誤讀或幻覺）。這些網址是給人看的，AI 自己取資料仍請呼叫 API，不要抓本站網頁。

組網址的原則：

- 網址裡的參數一律用**這次 API 實際回傳的值**（會議代碼、發言編號、IVOD_ID、姓名），不要憑記憶或猜測組；查不到值就不附連結。
- 中文要做網址編碼。
- 引用某一段話時，盡量連到**那一段**（下表的 `#` 錨點）：頁面會捲到那段、標亮，影片也會停在那一段，使用者可以直接聽原音確認。
- 回答涉及幾個重點就附幾個連結，每個連結說明打開會看到什麼。

| 回答的內容 | 給使用者的網址 | 參數來自 |
|---|---|---|
| 一場會議 | `https://lymeet.openfun.app/meet/{會議代碼}` | `/meets` 的 `會議代碼` |
| 公報裡的某一段發言（影片跳到那段） | `https://lymeet.openfun.app/meet/{會議代碼}#{發言編號}` | `/speeches` 的 `會議代碼`、`發言編號` |
| 公報裡的某一份文件 | `https://lymeet.openfun.app/meet/{會議代碼}?doc={文件編號}` | `/speeches` 的 `文件編號` |
| AI 轉錄稿的某個時間點（還沒有公報的會議） | `https://lymeet.openfun.app/meet/{會議代碼}#ai-{IVOD_ID}-{秒數}` | Full 影片的 `IVOD_ID`，秒數是從影片開頭算起的整數秒；頁面會找那支影片中不晚於該秒的段落 |
| 一場會議裡的某支 Full 影片 | `https://lymeet.openfun.app/meet/{會議代碼}?ivod={IVOD_ID}` | `/ivods` 的 `IVOD_ID` |
| 跨多天會議的某一天 | `https://lymeet.openfun.app/meet/{會議代碼}?date={YYYY-MM-DD}` | 會議的 `日期` |
| 長附件、長宣讀內容全文 | `https://lymeet.openfun.app/meet/{會議代碼}/speech/{發言編號}` | `發言編號` |
| 某位立委的發言 | `https://lymeet.openfun.app/legislator/{姓名}` | `/legislators` 的 `委員姓名` |
| 某位立委談某個主題的發言 | `https://lymeet.openfun.app/legislator/{姓名}?q={詞}` | 同上 |
| 某部法律的修法進度與相關會議 | `https://lymeet.openfun.app/law/{法律編號}` | `法律編號` |
| 邀請某機關列席的會議 | `https://lymeet.openfun.app/dept/{機關名稱}` | 會議的 `機關` |
| 搜尋發言 | `https://lymeet.openfun.app/search?q={詞}&tab=speech` | — |

公報定稿可以引用；AI 轉錄稿只能分享連結、回看影片，不要當作某人的原話引用。法律條文、對照表的細節請改附 lawtrace.tw 的網址（見該站 skill.md）。

## 7. 授權與聯絡

- 程式：BSD 3-Clause，原始碼 https://github.com/openfunltd/lymeet.openfun.app
- 資料：依各 API 的授權
- 聯絡：https://github.com/openfunltd/lymeet.openfun.app/issues
