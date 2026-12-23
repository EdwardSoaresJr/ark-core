<div class="ops-learn-prose">
    <h3>How a shop prices parts</h3>
    <p>Open <a href="{{ route('operations.settings.shop.edit', ['section' => 'financial', 'financial-tab' => 'parts']) }}">Settings → Financial Rules → Parts Pricing</a>. Save Draft keeps a proposal. Activate Pricing changes new work only. Existing repair orders keep stored prices.</p>

    <h3>Markup, gross profit, and margin</h3>
    <p>A part that costs $100 and sells for $150 has $50 gross profit. Markup is $50 ÷ $100 = 50%. Gross margin is $50 ÷ $150 = 33.33%. The percentages differ because markup uses cost and margin uses selling price.</p>

    <h3>Choosing a method</h3>
    <p>Parts Matrix is the traditional bracket editor. Use it when the shop already prices by cost bands.</p>
    <p>Target Gross Margin aims for one margin on every part. A $100 part at 40% margin sells for $166.67.</p>
    <p>Progressive Pricing follows reference selling prices, so nearby costs do not jump at a bracket edge. A gross profit adjustment changes only the profit dollars from the selected curve. 100% keeps the original gross profit. 110% increases gross profit by 10%. 90% reduces gross profit by 10%. This percentage is neither markup nor gross margin.</p>
    <p>Presets are editable starting points for a pricing group or one category. Loading a preset changes the draft only. A line-level gross margin target is not the same as a blended historical margin target.</p>

    <h3>Category exceptions</h3>
    <p>Categories can use the assigned pricing rule or a dedicated rule. A starting battery at 50% markup is a flat markup, not a full bracket matrix. Advisors do not enter a category. ARK classifies from the assigned group, supplier details, and the part description already on the line.</p>
    <p>Archive a system category to remove it from usable shop configuration without destroying the shared catalog. Delete only unused shop-created categories. Saving a category draft does not change live prices.</p>

    <h3>Compare and activate</h3>
    <p>Use the part calculator to compare one acquisition cost before running a historical simulation. Historical comparison replays past work. It is not a forecast of future revenue. Restricted billing channels keep recorded selling prices. Manual selling-price overrides stay available on the repair order.</p>
</div>
