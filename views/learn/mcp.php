<?= $this->partial('common/header') ?>
<div class="stack docpage" style="max-width:760px">
  <div class="doctabs" role="tablist"><a href="/learn" role="tab" aria-selected="false">立法院怎麼運作</a><a class="on" href="/learn/mcp" role="tab" aria-selected="true">使用 AI MCP</a><a href="/about" role="tab" aria-selected="false">關於資料</a></div>
  <div class="stack" style="gap:8px"><h1>使用 AI MCP</h1><p class="muted">把歐噴資料庫接進你的 AI，直接用問的查立法院的會議、發言與逐字稿。</p></div>
  <section class="panel stack" style="gap:8px"><h2>1. 先安裝歐噴資料庫 MCP</h2>
   <p>MCP 是讓 AI 工具連上外部資料的方式。本站的會議、發言、影片與逐字稿資料，都來自歐噴資料庫的立法院 API；在 Claude、ChatGPT、Gemini 或 Claude Code、Cursor 等工具裝好歐噴資料庫 MCP，AI 就能直接查同一份資料。</p>
   <p>安裝步驟依你用的工具不同，請照歐噴資料庫的串接指引操作：用歐噴帳號授權一次，不用處理 Token。</p>
   <p><a class="act primary" href="https://data.openfun.tw/mcp" target="_blank" rel="noopener">到歐噴資料庫 MCP 串接指引 ↗</a></p></section>
  <section class="panel stack" style="gap:8px"><h2>2. 裝好之後，可以在 LyMeet 這樣用</h2>
   <ul class="tips">
    <li><b>整理一場會議</b>：從本站會議頁網址複製會議代碼（例如 <code>委員會-11-5-23-21</code>），問 AI「幫我整理這場會議的重點」。一般質詢的會議可以請它整理每位委員問了什麼、官員怎麼回答；預算審查的會議可以請它整理各案的減列、凍結結果。</li>
    <li><b>追一位委員的發言</b>：「王育敏委員這個會期在委員會講過哪些跟長照有關的事？列出會議日期和重點」，再回本站對照原文、播放影片片段。可以請 AI 多用幾種說法一起找（長照、長期照顧、失智、看護），比較不會漏。</li>
    <li><b>找誰談過某個議題</b>：「最近一個月有哪些會議討論到核能？誰發言最多？」</li>
    <li><b>看官員怎麼答詢</b>：「經濟部長在這個會期被質詢時，對電價的說法有哪些？」不知道部長是誰也沒關係，AI 可以從發言者的機關找出來。</li>
    <li><b>還沒出公報的會議</b>：公報出版前，本站顯示的是 AI 轉錄稿。問 AI 時可以說「包含 AI 轉錄稿」，就能查到剛開完的會議；AI 轉錄稿可能有錯字或認錯人，引用前請回本站播放影片確認。</li>
    <li><b>跟法案、預算一起看</b>：歐噴資料庫也有法律條文、議案、預算等資料，可以請 AI 把會議發言跟相關的法案進度或預算書對照，例如「這場預算審查會議提案減列的科目，預算書原本編多少錢？」。</li>
   </ul></section>
  <section class="panel stack" style="gap:8px"><h2>使用前請知道</h2>
   <ul class="tips">
    <li>AI 的整理可能遺漏或說錯，重要內容請回本站看逐字稿原文、聽影片確認。</li>
    <li>可以引用的是公報定稿；AI 轉錄稿只適合當線索。詳見<a class="linkish" href="/about">關於資料</a>。</li>
    <li>「誰發言最多」這類統計是 AI 依關鍵字算出來的近似值：關鍵字可能也對到機關名稱（例如「核能」對到「核能安全委員會」），AI 轉錄稿一句話也可能被切成好幾則。</li>
    <li>MCP 只能查資料，不會修改任何資料；查詢次數受你的歐噴帳號額度限制。</li>
   </ul></section>
</div>
<?= $this->partial('common/footer') ?>
