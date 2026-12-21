document.querySelectorAll('[data-hive-widget-order]').forEach(list=>{
    list.querySelectorAll('[data-hive-widget-move]').forEach(button=>{
        button.hidden=false;
        button.addEventListener('click',()=>{
            const row=button.closest('li');
            const previous=button.dataset.hiveWidgetMove==='up';
            const sibling=previous?row.previousElementSibling:row.nextElementSibling;
            if(!sibling)return;
            sibling[previous?'before':'after'](row);
            button.focus();
        });
    });
});
