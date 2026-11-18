<form @linker('budget')
      @renderObject('budgetForm', ['render', 'state:read', 'state:write'])
      action="">
    <div>
        <label for="mouth">月</label>
        <input type="month" name="mouth">
    </div>
    <div>
        <label for="budget_threshold">臨界點</label>
        <input type="number" name="budget_threshold">
    </div>
    <div>
        <label for="budget_value">實際值</label>
        <input type="number" name="budget_value">
    </div>
    <button type="button"
            data-linker-call="create"
            data-linker-args="form"
            data-linker-on="click"
            data-linker-debounce="400">建立</button>
</form>