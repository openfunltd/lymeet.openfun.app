<?= $this->partial('common/header') ?>
<div class="stack docpage" style="max-width:760px">
  <div class="doctabs" role="tablist"><a href="/learn" role="tab" aria-selected="false">立法院怎麼運作</a><a class="on" href="/learn/ai" role="tab" aria-selected="true">AI 轉錄流程</a><a href="/learn/mcp" role="tab" aria-selected="false">使用 AI MCP</a><a href="/about" role="tab" aria-selected="false">關於資料</a></div>
  <div class="stack" style="gap:8px"><h1>AI 轉錄流程</h1><p class="muted">本站的 AI 轉錄稿、AI 修正稿是怎麼產生的，可以信任到什麼程度。</p></div>

  <section class="panel stack" style="gap:8px" id="ai-why"><h2>1. 為什麼需要 AI 轉錄稿</h2>
   <p><b>公報要等 2～4 週。</b>立法院的正式紀錄是公報，會議結束後約 2～4 週才出版。這段期間只能看影片，很難查到某位委員說了什麼、官員怎麼回答。我們用 AI 先把會議影片轉成文字，填補這段空檔。</p>
   <p><b>公報只有文字，沒有影片時間。</b>公報只在每位委員開始質詢時標一次時間，而且只到「幾時幾分」；官員的回答、委員的追問都沒有時間。例如 114 年 12 月 10 日教育及文化委員會的公報：</p>
   <div class="panel" style="background:var(--fill);font-size:.9375rem"><p style="margin:0">柯委員志恩：<b>（9時21分）</b>謝謝召委，是不是請李遠部長？</p><p style="margin:6px 0 0">李部長遠：柯委員好。</p><p style="margin:6px 0 0">柯委員志恩：部長好。因為召委今天排了時程……</p><p style="margin:6px 0 0">李部長遠：跟委員報告，我們去年11月就開始啟動下一屆委員的徵選……</p></div>
   <p>只有第一句知道大約在 9 時 21 分，後面每一句在影片的哪裡都不知道。所以我們也把公報的每一句話對到影片的正確時間，點一下就能聽原音。</p></section>

  <section class="panel stack" style="gap:10px" id="ai-flow"><h2>2. AI 轉錄流程</h2>
   <p><b>原則：只用 AI「還原」會議裡真正說過的話，不用 AI「生成」新內容。</b>AI 做的是把聲音轉成文字、認出是誰在說話；不產生摘要，也不寫評論。</p>
   <h3>① 把公報對上影片時間</h3>
   <p>先用語音辨識模型 Whisper，把立法院 IVOD 的會議影片轉成一句一句、帶有影片時間的文字。這份文字大致正確，但沒有標點、人名和專有名詞常有錯字，也分不出是誰在說話。接著把它跟公報逐句比對：兩邊的字讀音接近、順序一致，就能確定公報的這一句在影片的哪裡。</p>
   <div class="panel stack" style="background:var(--fill);font-size:.9375rem;gap:6px"><p style="margin:0" class="small muted">上面那場會議，Whisper 在影片 48 分 22 秒聽到的是：</p><p style="margin:0">謝謝<u>趙偉</u> 我們是不是請<u>黎院</u>部長柯委員你好好 部長好因為今天<u>趙偉</u>排的這個時程所以我們昨天開了一個<u>公式</u>的預備會議</p><p style="margin:0" class="small muted">「趙偉」是召委、「黎院」是李遠、「公式」是公視，三個人的話也混成一句。但跟公報比對後，可以確定柯志恩委員的第一句在影片 48 分 22 秒，也就是 9 時 21 分 18 秒，跟公報標的「9時21分」一致；後面李部長的回答、柯委員的追問，也都依序對到各自的影片時間。</p></div>

   <h3>② 建立發言者聲音資料庫</h3>
   <p>公報寫了每一段是誰說的，對上影片時間後，就知道影片裡每一段聲音屬於誰。我們用 pyannote 從這些段落取出每個人的聲音特徵，累積成資料庫。新的影片進來時，拿每一段聲音去比對資料庫，找最像的人。</p>
   <div class="panel stack" style="background:var(--fill);font-size:.9375rem;gap:6px"><p style="margin:0">例如公報記載柯志恩委員在 9 時 21 分開始質詢，影片這段聲音就成為柯志恩委員的聲音樣本；一位官員在好幾場會議答詢過，就會累積好幾段樣本。資料庫每天用新出版的公報更新，目前有約 1,500 筆立法委員與官員的聲音特徵。</p></div>

   <h3>③ 產生 AI 轉錄稿</h3>
   <p>新會議的影片上架後，用 Whisper 轉成文字，再用聲音資料庫猜每一段的發言者，就成了 AI 轉錄稿。大部分內容正確，但仍有錯字、同音字；聲音比對沒有把握時，會議頁會標「發言者待確認」，也可能猜錯人。</p>
   <div class="panel stack" style="background:var(--fill);font-size:.9375rem;gap:6px"><p style="margin:0" class="small muted">一場經濟委員會的 AI 轉錄稿：</p><p style="margin:0"><b>李處長奇：</b>好，那個<u>金服</u>要不要回應。</p><p style="margin:0" class="small muted">這句其實是主席請經濟部回應：聲音比對猜錯了發言者，「經濟部」也被聽成「金服」。這類錯誤要靠下一步修正。</p></div>

   <h3>④ 依規則修整成 AI 修正稿</h3>
   <p>我們訂了一套整理規則，讓大型語言模型（LLM）照規則修整 AI 轉錄稿，主要修正人名、法案名、機關名、預算科目的錯字，以及標錯的發言者，成為 AI 修正稿。每一處修改都要記下理由，以下是實際的修正紀錄：</p>
   <div class="panel stack" style="background:var(--fill);font-size:.9375rem;gap:6px">
    <p style="margin:0"><b>立委名字</b>　好，謝謝<u>柯執政</u>委員……接下來是<u>羅廷衛文</u>請質詢<br>→ 好，謝謝<b>柯志恩</b>委員……接下來是<b>羅廷瑋委員</b>請質詢<br><span class="small muted">理由：立委名單裡讀音相同或相近的名字</span></p>
    <p style="margin:0"><b>發言者</b>　〔在場人員〕好謝謝<u>程章培文</u>教授，那接下來第三位發言，請臺北大學我們<u>程志華</u>教授。<br>→〔<b>主席</b>〕好，謝謝<b>陳張培倫</b>教授，接下來第三位發言，請臺北大學<b>陳志華</b>教授。<br><span class="small muted">理由：致謝並點名下一位發言的是主席；學者姓名照當天的發言名單</span></p>
    <p style="margin:0"><b>預算科目</b>　我們看第三<u>部</u>的，氣象<u>測炮</u>，我們<u>並按</u>處理25到30案<br>→ 我們看第3<b>目</b>的氣象<b>測報</b>，我們<b>併案</b>處理25到30案<br><span class="small muted">理由：中央氣象署預算書的「第3目 氣象測報」；案號不動</span></p>
    <p style="margin:0"><b>沒把握就不改</b>　來<u>黃電影</u>委員，我請教參謀長……<br>→ 來，<b>黃電影</b>委員。我請教參謀長……<br><span class="small muted">理由：名單裡找不到讀音相近的立委，保留原字，不自己猜一個名字</span></p>
    <p style="margin:0"><b>語音辨識自己產生的文字</b>　案號三，我們保留，案號三。<br>→（刪除）<br><span class="small muted">理由：同一時段沒有人這樣說，是語音辨識模型在雜音中自己產生的重複句</span></p>
   </div>
   <h3>AI 修正稿的規則：只能修，不能寫</h3>
   <p>規則的重點是讓 LLM 只能修正聽錯的字，不能寫出會議裡沒有說過的話：</p>
   <ul class="tips">
    <li>只能換成<b>讀音相同或相近</b>的字詞；讀音差很多的一律不換，就算上下文看起來很明顯也一樣。</li>
    <li>立法委員的名字只能換成當屆在職立委名單裡、至少一個字同音的名字；找不到就保留原字，不自己編一個名字。</li>
    <li>法案名、機關名、預算科目只能換成當天議程或預算書上的正式寫法。</li>
    <li>不能加入原文沒有的詞；數字、金額、日期、案號、條號一律不動。</li>
    <li>不能把否定改成肯定，不能改變發言者的立場或語氣。</li>
    <li>可以刪掉「那個」「嗯」等口語贅詞，以及語音辨識重複出現的句子；可以加標點符號。</li>
    <li>改發言者要有文字上的根據，例如主席點名「請○○委員發言」、委員說「謝謝主席」；沒有把握就保留原來的判斷。</li>
    <li>沒有把握的字詞，保留原字。</li>
   </ul></section>

  <section class="panel stack" style="gap:8px" id="ai-speed"><h2>3. 多快可以看到</h2>
   <p>目前要等 IVOD 的完整會議影片上架後才開始處理。以最近的會議為例：</p>
   <div class="stline">
    <div class="stp"><span class="status">會議結束</span><p>IVOD 完整影片上架、下載</p></div><span class="arr" aria-hidden="true">→</span>
    <div class="stp"><span class="status ai">AI 轉錄稿</span><p>通常在會議結束後約 40 分鐘放上</p></div><span class="arr" aria-hidden="true">→</span>
    <div class="stp"><span class="status ai">AI 修正稿</span><p>再約 15 分鐘到 1 小時，會議越長越久</p></div><span class="arr" aria-hidden="true">→</span>
    <div class="stp"><span class="status gz">公報定稿</span><p>約 2～4 週後出版，自動取代 AI 版本</p></div>
   </div>
   <p>我們正在研究直接從立法院的直播轉錄，讓會議還在進行時就能看到逐字稿。</p></section>

  <section class="panel stack" style="gap:8px" id="ai-limits"><h2>4. 使用時要注意</h2>
   <ul class="tips">
    <li>AI 轉錄稿、AI 修正稿都<b>不是正式紀錄</b>。引用請以公報為準，或播放那一段影片確認原音。</li>
    <li>可能有錯字（特別是人名、專有名詞）、認錯發言者，或漏掉收音不清楚的段落。</li>
    <li>規則限制 AI 只能修、不能寫，但仍可能把一個字改錯；有疑問時請播放那一段影片。</li>
    <li>會議頁的段落目錄旁會標出目前看到的是「AI轉錄」「AI修正」還是「公報」。公報出版後，本站會自動換成公報，並保留每一句的影片時間。</li>
   </ul>
   <p class="small"><a href="/about#about-version">各版本的說明與會議頁上的標示 →</a></p></section>
</div>
<?= $this->partial('common/footer') ?>
