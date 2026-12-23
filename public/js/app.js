(() => {
  if (document.documentElement.dataset.appMode !== 'demo') {
    document.querySelectorAll('[data-menu-toggle]').forEach((button) => button.addEventListener('click', () => document.getElementById('sidebar')?.classList.toggle('open')));
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => button.addEventListener('click', () => {
      document.documentElement.dataset.theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    }));
    document.querySelectorAll('[data-auth-tab]').forEach((tab) => tab.addEventListener('click', () => {
      const selected = tab.dataset.authTab;
      document.querySelectorAll('[data-auth-tab]').forEach((item) => item.classList.toggle('active', item === tab));
      document.querySelectorAll('[data-auth-form]').forEach((form) => form.classList.toggle('hidden', form.dataset.authForm !== selected));
    }));
    document.querySelectorAll('canvas').forEach((canvas) => {
      const width = Math.max(canvas.clientWidth || 320, 220);
      const height = Number(canvas.getAttribute('height')) || 200;
      const ratio = window.devicePixelRatio || 1;
      canvas.width = width * ratio;
      canvas.height = height * ratio;
      const ctx = canvas.getContext('2d');
      ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
      const ink = getComputedStyle(document.documentElement).getPropertyValue('--muted').trim();
      const grid = getComputedStyle(document.documentElement).getPropertyValue('--line').trim();
      if (canvas.dataset.labels && canvas.dataset.income && canvas.dataset.expense) {
        const labels = JSON.parse(canvas.dataset.labels);
        const income = JSON.parse(canvas.dataset.income);
        const expenses = JSON.parse(canvas.dataset.expense);
        const max = Math.max(1, ...income, ...expenses);
        const left = 35, right = width - 10, top = 14, bottom = height - 27;
        [[income, '#258b79'], [expenses, '#e5a292']].forEach(([series, color]) => {
          ctx.strokeStyle = color;
          ctx.lineWidth = 2.5;
          ctx.beginPath();
          series.forEach((value, index) => {
            const x = labels.length === 1 ? (left + right) / 2 : left + (right - left) * index / (labels.length - 1);
            const y = bottom - value / max * (bottom - top);
            if (index === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
          });
          ctx.stroke();
        });
        labels.forEach((label, index) => {
          const x = labels.length === 1 ? (left + right) / 2 : left + (right - left) * index / (labels.length - 1);
          ctx.fillStyle = ink;
          ctx.font = '9px Segoe UI, sans-serif';
          ctx.textAlign = 'center';
          ctx.fillText(label, x, height - 8);
        });
      } else if (canvas.dataset.labels && canvas.dataset.values && canvas.id !== 'dailyExpenseChart') {
        const values = JSON.parse(canvas.dataset.values);
        const labels = JSON.parse(canvas.dataset.labels);
        const total = values.reduce((sum, value) => sum + Number(value), 0);
        if (total > 0) {
          const centerX = Math.min(width * .43, 105);
          const centerY = height / 2;
          const radius = Math.min(75, height * .38);
          let start = -Math.PI / 2;
          ['#258b79', '#d98b72', '#8573b4', '#6093bd', '#daa647', '#55a98b'].forEach((color, index) => {
            const end = start + Number(values[index] || 0) / total * Math.PI * 2;
            ctx.beginPath();
            ctx.strokeStyle = color;
            ctx.lineWidth = 19;
            ctx.arc(centerX, centerY, radius, start, end - .02);
            ctx.stroke();
            ctx.fillStyle = ink;
            ctx.font = '10px Segoe UI, sans-serif';
            ctx.textAlign = 'right';
            if (index < 5 && values[index]) ctx.fillText(`${labels[index]} · ${Math.round(values[index] / total * 100)}%`, width - 8, 24 + index * 22);
            start = end;
          });
        } else {
          ctx.strokeStyle = grid;
          ctx.lineWidth = 18;
          ctx.beginPath();
          ctx.arc(width / 2, height / 2, Math.min(70, height * .35), 0, Math.PI * 2);
          ctx.stroke();
        }
      } else if (canvas.dataset.income !== undefined && canvas.dataset.expense !== undefined) {
        const values = [Number(canvas.dataset.income), Number(canvas.dataset.expense)];
        const max = Math.max(1, ...values);
        const chartHeight = height - 48;
        ctx.font = '10px Segoe UI, sans-serif';
        values.forEach((value, index) => {
          const x = width * (index ? .62 : .28);
          const barHeight = Math.max(2, value / max * chartHeight);
          ctx.fillStyle = index ? '#e5a292' : '#258b79';
          ctx.fillRect(x, height - 31 - barHeight, Math.min(42, width * .15), barHeight);
          ctx.fillStyle = ink;
          ctx.textAlign = 'center';
          ctx.fillText(index ? 'مصروفات' : 'دخل', x + Math.min(42, width * .15) / 2, height - 10);
          ctx.fillText(Math.round(value).toLocaleString('ar-EG'), x + Math.min(42, width * .15) / 2, height - 37 - barHeight);
        });
      } else if (canvas.dataset.labels && canvas.dataset.values) {
        const values = JSON.parse(canvas.dataset.values);
        const labels = JSON.parse(canvas.dataset.labels);
        const max = Math.max(1, ...values);
        const left = 35, right = width - 10, top = 14, bottom = height - 27;
        for (let mark = 0; mark <= 3; mark += 1) {
          const y = top + (bottom - top) * mark / 3;
          ctx.strokeStyle = grid;
          ctx.beginPath();
          ctx.moveTo(left, y);
          ctx.lineTo(right, y);
          ctx.stroke();
        }
        ctx.strokeStyle = '#258b79';
        ctx.lineWidth = 2.5;
        ctx.beginPath();
        values.forEach((value, index) => {
          const x = labels.length === 1 ? (left + right) / 2 : left + (right - left) * index / (labels.length - 1);
          const y = bottom - value / max * (bottom - top);
          if (index === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
        });
        ctx.stroke();
      }
    });
    return;
  }
  const STORE_KEY = 'mizanati-demo-v1';
  const expenseCategories = ['الطعام والشراب', 'المواصلات', 'السكن والإيجار', 'الفواتير', 'التسوق', 'الصحة والأدوية', 'التعليم', 'الترفيه', 'الاتصالات والإنترنت', 'مصروفات أخرى'];
  const incomeCategories = ['راتب شهري', 'عمل حر', 'دخل إضافي', 'مكافآت', 'دخل آخر'];
  const palette = ['#258b79', '#d98b72', '#8573b4', '#6093bd', '#daa647', '#55a98b'];
  const egp = new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP', maximumFractionDigits: 0 });
  const today = new Date();
  const dateString = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
  const offsetDate = (days) => {
    const date = new Date();
    date.setDate(date.getDate() + days);
    return dateString(date);
  };
  const currentMonth = dateString(new Date(today.getFullYear(), today.getMonth(), 1)).slice(0, 7);
  const previousMonth = dateString(new Date(today.getFullYear(), today.getMonth() - 1, 1)).slice(0, 7);
  const seededState = () => ({
    budget: 10000,
    incomes: [
      { id: 'i1', title: 'راتب شهري', amount: 18000, category: 'راتب شهري', date: offsetDate(-2), detail: 'fixed', note: '' },
      { id: 'i2', title: 'عمل حر', amount: 2500, category: 'عمل حر', date: offsetDate(-7), detail: 'extra', note: '' },
    ],
    expenses: [
      { id: 'e1', title: 'مشتريات المنزل', amount: 820, category: 'الطعام والشراب', date: offsetDate(-1), detail: 'card', note: '' },
      { id: 'e2', title: 'مواصلات أسبوعية', amount: 310, category: 'المواصلات', date: offsetDate(-2), detail: 'cash', note: '' },
      { id: 'e3', title: 'فاتورة الإنترنت', amount: 450, category: 'الاتصالات والإنترنت', date: offsetDate(-3), detail: 'bank', note: '' },
      { id: 'e4', title: 'اشتراك نادي', amount: 600, category: 'الترفيه', date: offsetDate(-6), detail: 'wallet', note: '' },
      { id: 'e5', title: 'مشتريات المنزل', amount: 540, category: 'الطعام والشراب', date: offsetDate(-9), detail: 'card', note: '' },
      { id: 'e6', title: 'مشتريات المنزل', amount: 920, category: 'الطعام والشراب', date: `${previousMonth}-${String(Math.min(17, new Date(today.getFullYear(), today.getMonth(), 0).getDate())).padStart(2, '0')}`, detail: 'card', note: '' },
      { id: 'e7', title: 'مواصلات', amount: 280, category: 'المواصلات', date: `${previousMonth}-08`, detail: 'cash', note: '' },
    ],
    goals: [{ id: 'g1', name: 'صندوق الطوارئ', target: 25000, saved: 4500, date: '', contributions: [] }],
    notices: [],
  });
  let state;
  try {
    const stored = localStorage.getItem(STORE_KEY);
    state = stored ? JSON.parse(stored) : seededState();
    if (!state || !Array.isArray(state.incomes) || !Array.isArray(state.expenses) || !Array.isArray(state.goals)) {
      state = seededState();
      notify('صيغة البيانات المحفوظة غير معروفة؛ بدأ عرض جديد ببيانات تجريبية.', 'warning');
    }
  } catch {
    state = seededState();
    notify('تعذّر قراءة بيانات العرض المحفوظة؛ ستُستخدم بيانات جديدة في الذاكرة.', 'warning');
  }
  if (!Array.isArray(state.notices)) state.notices = [];
  if (!Number.isFinite(Number(state.budget))) state.budget = 0;

  const byId = (id) => document.getElementById(id);
  const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[char]));
  const monthOf = (date) => String(date).slice(0, 7);
  const monthIncomes = () => state.incomes.filter((item) => monthOf(item.date) === currentMonth);
  const monthExpenses = () => state.expenses.filter((item) => monthOf(item.date) === currentMonth);
  const sum = (items) => items.reduce((total, item) => total + Number(item.amount || 0), 0);

  function persist() {
    try {
      localStorage.setItem(STORE_KEY, JSON.stringify(state));
      return true;
    } catch (error) {
      notify('لم يتم حفظ التغيير في المتصفح. تحقق من مساحة التخزين أو إعدادات الخصوصية.', 'error');
      return false;
    }
  }

  function notify(message, type = 'success') {
    let stack = byId('demo-alert-stack');
    if (!stack) {
      stack = document.createElement('div');
      stack.id = 'demo-alert-stack';
      stack.className = 'demo-alert-stack';
      stack.setAttribute('aria-live', 'polite');
      document.body.appendChild(stack);
    }
    const alert = document.createElement('div');
    alert.className = `alert alert-${type === 'error' ? 'error' : type === 'warning' ? 'warning' : 'success'}`;
    alert.textContent = message;
    stack.appendChild(alert);
    window.setTimeout(() => alert.remove(), 4000);
  }

  function cssColor(name) {
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  }

  function prepareCanvas(canvas) {
    if (!canvas) return null;
    const width = Math.max(canvas.clientWidth || 320, 220);
    const height = Number(canvas.getAttribute('height')) || 200;
    const ratio = window.devicePixelRatio || 1;
    canvas.width = width * ratio;
    canvas.height = height * ratio;
    const context = canvas.getContext('2d');
    context.setTransform(ratio, 0, 0, ratio, 0, 0);
    context.clearRect(0, 0, width, height);
    return { context, width, height };
  }

  function drawBars(canvas, first, second, firstLabel = 'دخل', secondLabel = 'مصروفات') {
    const setup = prepareCanvas(canvas);
    if (!setup) return;
    const { context: ctx, width, height } = setup;
    const ink = cssColor('--muted');
    const grid = cssColor('--line');
    const max = Math.max(1, ...first, ...(second || []));
    const chartTop = 16;
    const chartBottom = height - 31;
    const chartHeight = chartBottom - chartTop;
    ctx.font = '10px Segoe UI, sans-serif';
    ctx.textAlign = 'right';
    ctx.fillStyle = ink;
    for (let line = 0; line <= 3; line += 1) {
      const y = chartTop + chartHeight * line / 3;
      ctx.strokeStyle = grid;
      ctx.beginPath();
      ctx.moveTo(36, y);
      ctx.lineTo(width - 9, y);
      ctx.stroke();
      ctx.fillText(Math.round(max * (3 - line) / 3).toLocaleString('ar-EG'), 31, y + 3);
    }
    const count = first.length;
    const groupWidth = (width - 51) / count;
    const barWidth = second ? Math.min(20, groupWidth * .28) : Math.min(25, groupWidth * .45);
    for (let index = 0; index < count; index += 1) {
      const center = 42 + groupWidth * index + groupWidth / 2;
      const aHeight = Math.max(2, first[index] / max * chartHeight);
      ctx.fillStyle = cssColor('--teal');
      ctx.beginPath();
      ctx.roundRect(center - barWidth - 2, chartBottom - aHeight, barWidth, aHeight, 5);
      ctx.fill();
      if (second) {
        const bHeight = Math.max(2, second[index] / max * chartHeight);
        ctx.fillStyle = '#e5a292';
        ctx.beginPath();
        ctx.roundRect(center + 2, chartBottom - bHeight, barWidth, bHeight, 5);
        ctx.fill();
      }
      if (count < 4 || index % Math.ceil(count / 6) === 0 || index === count - 1) {
        ctx.fillStyle = ink;
        ctx.textAlign = 'center';
        ctx.fillText(['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'][index] || `${index + 1}`, center, height - 10);
      }
    }
    if (canvas.id === 'incomeExpenseChart' || canvas.id === 'report-income-expense') {
      const income = first[0] || 0;
      const expenses = second?.[0] || 0;
      ctx.textAlign = 'right';
      ctx.fillStyle = ink;
      ctx.fillText(`${firstLabel}: ${egp.format(income)}`, width - 12, 12);
      ctx.textAlign = 'left';
      ctx.fillText(`${secondLabel}: ${egp.format(expenses)}`, 42, 12);
    }
  }

  function drawTrend(canvas, labels, income, expenses) {
    const setup = prepareCanvas(canvas);
    if (!setup || !labels.length) return;
    const { context: ctx, width, height } = setup;
    const max = Math.max(1, ...income, ...expenses);
    const left = 37;
    const right = width - 12;
    const top = 20;
    const bottom = height - 31;
    const plotHeight = bottom - top;
    const plotWidth = right - left;
    const ink = cssColor('--muted');
    const grid = cssColor('--line');
    ctx.font = '9px Segoe UI, sans-serif';
    ctx.textAlign = 'right';
    ctx.fillStyle = ink;
    for (let mark = 0; mark <= 3; mark += 1) {
      const y = top + plotHeight * mark / 3;
      ctx.strokeStyle = grid;
      ctx.beginPath();
      ctx.moveTo(left, y);
      ctx.lineTo(right, y);
      ctx.stroke();
      ctx.fillText(Math.round(max * (3 - mark) / 3).toLocaleString('ar-EG'), left - 5, y + 3);
    }
    const point = (index, value) => ({
      x: labels.length === 1 ? left + plotWidth / 2 : left + plotWidth * index / (labels.length - 1),
      y: bottom - value / max * plotHeight,
    });
    [[income, cssColor('--teal')], [expenses, '#e5a292']].forEach(([values, color]) => {
      ctx.strokeStyle = color;
      ctx.lineWidth = 2.5;
      ctx.beginPath();
      values.forEach((value, index) => {
        const p = point(index, value);
        if (index === 0) ctx.moveTo(p.x, p.y);
        else ctx.lineTo(p.x, p.y);
      });
      ctx.stroke();
      values.forEach((value, index) => {
        const p = point(index, value);
        ctx.fillStyle = color;
        ctx.beginPath();
        ctx.arc(p.x, p.y, 3.5, 0, Math.PI * 2);
        ctx.fill();
      });
    });
    labels.forEach((label, index) => {
      if (labels.length > 4 && index % 2 !== 0 && index !== labels.length - 1) return;
      ctx.fillStyle = ink;
      ctx.textAlign = 'center';
      ctx.fillText(label, point(index, 0).x, height - 10);
    });
  }

  function drawDonut(canvas, entries, legendId) {
    const setup = prepareCanvas(canvas);
    if (!setup) return;
    const { context: ctx, width, height } = setup;
    const total = entries.reduce((acc, item) => acc + item.value, 0);
    const centerX = Math.min(width * .44, 100);
    const centerY = height / 2;
    const radius = Math.min(75, height * .37);
    let angle = -Math.PI / 2;
    if (total <= 0) {
      ctx.strokeStyle = cssColor('--line');
      ctx.lineWidth = 19;
      ctx.beginPath();
      ctx.arc(centerX, centerY, radius, 0, Math.PI * 2);
      ctx.stroke();
      return;
    }
    entries.forEach((entry, index) => {
      const next = angle + entry.value / total * Math.PI * 2;
      ctx.strokeStyle = palette[index % palette.length];
      ctx.lineWidth = 19;
      ctx.lineCap = 'round';
      ctx.beginPath();
      ctx.arc(centerX, centerY, radius, angle, next - .025);
      ctx.stroke();
      angle = next;
    });
    const legend = byId(legendId);
    if (legend) {
      legend.innerHTML = entries.slice(0, 5).map((entry, index) => `<span><i style="background:${palette[index % palette.length]}"></i>${escapeHtml(entry.name)} · ${Math.round(entry.value / total * 100)}%</span>`).join('');
    }
  }

  function categoriesSummary(items) {
    const totals = new Map();
    items.forEach((item) => totals.set(item.category || 'أخرى', (totals.get(item.category || 'أخرى') || 0) + Number(item.amount)));
    return [...totals].map(([name, value]) => ({ name, value })).sort((a, b) => b.value - a.value);
  }

  function updateBudget() {
    const spent = sum(monthExpenses());
    const ratio = state.budget > 0 ? spent / state.budget * 100 : 0;
    const remaining = Math.max(0, state.budget - spent);
    const setText = (id, value) => { if (byId(id)) byId(id).textContent = value; };
    setText('budget-spent', egp.format(spent));
    setText('budget-total', egp.format(state.budget));
    setText('budget-percent', `${Math.round(ratio)}% مستخدمة`);
    setText('budget-left', `${egp.format(remaining)} متبقية`);
    setText('budget-note', state.budget <= 0 ? 'حدد ميزانيتك الشهرية لتفعيل المتابعة.' :
      ratio >= 100 ? 'تجاوزت الحد الشهري؛ راجع مصروفاتك قبل الالتزامات الجديدة.' :
        ratio >= 90 ? 'اقتربت من استهلاك الميزانية بالكامل.' : 'أنت تتابع ميزانيتك بشكل جيد. استمر على هذا النهج.');
    ['budget-progress', 'budget-page-progress'].forEach((id) => {
      if (!byId(id)) return;
      byId(id).style.width = `${Math.min(100, ratio)}%`;
      byId(id).className = ratio >= 100 ? 'danger' : ratio >= 75 ? 'warning' : '';
    });
    setText('budget-page-spent', egp.format(spent));
    setText('budget-page-total', egp.format(state.budget));
    setText('budget-page-percent', `${Math.round(ratio)}% مستخدمة`);
    setText('budget-page-left', `${egp.format(remaining)} متبقية`);
    setText('stat-remaining', egp.format(remaining));
    setText('stat-budget-caption', `${Math.round(ratio)}% مستهلكة`);
    if (byId('budget-input')) byId('budget-input').value = state.budget;
    const categories = categoriesSummary(monthExpenses());
    if (byId('budget-categories')) {
      byId('budget-categories').innerHTML = categories.length ? categories.map((item) =>
        `<div class="category-usage"><div class="goal-line-head"><b>${escapeHtml(item.name)}</b><span>${egp.format(item.value)}</span></div><div class="progress-track"><span style="width:${state.budget ? Math.min(100, item.value / state.budget * 100) : 0}%"></span></div></div>`).join('') : '<div class="empty-state">أضف مصروفاتك لعرض استهلاك التصنيفات.</div>';
    }
    let noticeAdded = false;
    if (ratio >= 75) {
      const threshold = ratio >= 100 ? 'over' : ratio >= 90 ? '90' : '75';
      const level = ratio >= 100 ? 'تجاوزت الميزانية الشهرية المحددة.' : ratio >= 90 ? 'استهلكت 90% من ميزانيتك.' : 'وصل استهلاك الميزانية إلى 75%.';
      const key = `${currentMonth}:${threshold}`;
      if (!state.notices.some((notice) => notice.key === key)) {
        state.notices.unshift({ id: crypto.randomUUID?.() || String(Date.now()), key, message: level, read: false, date: dateString(today) });
        noticeAdded = true;
      }
    }
    if (noticeAdded) persist();
    setText('dashboard-notice', state.notices.some((notice) => !notice.read) ? state.notices.filter((notice) => !notice.read).map((notice) => notice.message).join(' · ') : 'لا توجد تنبيهات جديدة.');
    const dot = document.querySelector('.notice-dot');
    if (dot) dot.hidden = !state.notices.some((notice) => !notice.read);
  }

  function renderTable(kind, search = '', category = '') {
    const items = (kind === 'income' ? state.incomes : state.expenses)
      .filter((item) => (!search || item.title.toLowerCase().includes(search.toLowerCase())) && (!category || item.category === category))
      .sort((a, b) => b.date.localeCompare(a.date));
    const body = byId(`${kind}-table`);
    if (!body) return;
    body.innerHTML = items.length ? items.map((item) => `<tr><td><b>${escapeHtml(item.title)}</b>${item.note ? `<small class="table-sub">${escapeHtml(item.note)}</small>` : ''}</td><td>${escapeHtml(item.category)}</td><td class="${kind === 'income' ? 'text-income' : 'text-expense'}">${kind === 'income' ? '+' : '−'}${egp.format(item.amount)}</td><td>${escapeHtml(item.date)}</td><td>${kind === 'income' ? (item.detail === 'fixed' ? 'ثابت' : 'إضافي') : ({ cash: 'نقدًا', card: 'بطاقة', bank: 'تحويل', wallet: 'محفظة', other: 'أخرى' }[item.detail] || 'نقدًا')}</td><td><button class="icon-button small danger-icon" data-delete-kind="${kind}" data-delete-id="${escapeHtml(item.id)}" aria-label="حذف العملية">×</button></td></tr>`).join('') : '<tr><td colspan="6"><div class="empty-state">لا توجد عمليات تطابق البحث.</div></td></tr>';
    const total = sum(items);
    const countLabel = `${items.length} عملية · ${egp.format(total)}`;
    const totalElement = byId(`${kind}-total`);
    if (totalElement) totalElement.textContent = countLabel;
  }

  function renderGoals() {
    const list = byId('goals-list');
    const dash = byId('dashboard-goals');
    const markup = state.goals.map((goal) => {
      const percent = goal.target > 0 ? Math.min(100, Number(goal.saved) / Number(goal.target) * 100) : 0;
      return `<article class="panel goal-card"><div class="goal-card-top"><span class="goal-badge">◎</span><button class="button button-secondary" data-contribute="${escapeHtml(goal.id)}">＋ إضافة ادخار</button></div><h3>${escapeHtml(goal.name)}</h3><div class="budget-amount"><strong>${egp.format(goal.saved)}</strong><span>من ${egp.format(goal.target)}</span></div><div class="progress-track large"><span class="violet-fill" style="width:${percent}%"></span></div><div class="progress-caption"><span>${Math.round(percent)}% مكتمل</span><span>المتبقي ${egp.format(Math.max(0, goal.target - goal.saved))}</span></div>${goal.date ? `<div class="goal-deadline">التاريخ المستهدف: ${escapeHtml(goal.date)}</div>` : ''}</article>`;
    }).join('');
    if (list) list.innerHTML = markup || '<div class="panel empty-wide empty-state"><h3>ابدأ بهدف ادخار واضح</h3><p>خطط للطوارئ وتابع تقدمك خطوة بخطوة.</p><button class="button button-primary" id="empty-add-goal">إنشاء أول هدف</button></div>';
    if (dash) dash.innerHTML = state.goals.slice(0, 3).map((goal) => {
      const percent = goal.target ? Math.min(100, goal.saved / goal.target * 100) : 0;
      return `<div class="goal-line"><div class="goal-line-head"><b>${escapeHtml(goal.name)}</b><span>${Math.round(percent)}%</span></div><div class="progress-track"><span class="violet-fill" style="width:${percent}%"></span></div><small>${egp.format(goal.saved)} من ${egp.format(goal.target)}</small></div>`;
    }).join('') || '<div class="empty-state compact">أضف هدفًا للادخار واجعله أقرب.</div>';
  }

  function updateReports() {
    const totalIncome = sum(state.incomes);
    const totalExpense = sum(state.expenses);
    const monthIncome = sum(monthIncomes());
    const monthExpense = sum(monthExpenses());
    const categoryRows = categoriesSummary(monthExpenses());
    const categoryFilter = byId('expense-category-filter');
    if (categoryFilter && categoryFilter.options.length <= 1) {
      expenseCategories.forEach((category) => {
        const option = document.createElement('option');
        option.value = category;
        option.textContent = category;
        categoryFilter.appendChild(option);
      });
    }
    const setText = (id, value) => { if (byId(id)) byId(id).textContent = value; };
    setText('stat-balance', egp.format(totalIncome - totalExpense));
    setText('stat-income', egp.format(monthIncome));
    setText('stat-expense', egp.format(monthExpense));
    setText('stat-saving', `${monthIncome ? Math.max(0, (monthIncome - monthExpense) / monthIncome * 100).toFixed(1) : '0.0'}%`);
    setText('stat-count', String(state.incomes.length + state.expenses.length));
    setText('report-income', egp.format(totalIncome));
    setText('report-expense', egp.format(totalExpense));
    setText('report-net', egp.format(totalIncome - totalExpense));
    setText('welcome-period', `ملخص شهر ${new Intl.DateTimeFormat('ar-EG', { month: 'long', year: 'numeric' }).format(today)}`);
    drawBars(byId('incomeExpenseChart'), [monthIncome], [monthExpense]);
    drawBars(byId('report-income-expense'), [totalIncome], [totalExpense]);
    const trendLabels = [];
    const incomeTrend = [];
    const expenseTrend = [];
    for (let offset = 5; offset >= 0; offset -= 1) {
      const date = new Date(today.getFullYear(), today.getMonth() - offset, 1);
      const key = dateString(date).slice(0, 7);
      trendLabels.push(new Intl.DateTimeFormat('ar-EG', { month: 'short' }).format(date));
      incomeTrend.push(sum(state.incomes.filter((item) => monthOf(item.date) === key)));
      expenseTrend.push(sum(state.expenses.filter((item) => monthOf(item.date) === key)));
    }
    drawTrend(byId('sixMonthChart'), trendLabels, incomeTrend, expenseTrend);
    drawDonut(byId('categoryChart'), categoryRows, 'category-legend');
    drawDonut(byId('report-categories'), categoriesSummary(state.expenses), null);
    renderTable('income');
    renderTable('expense', byId('expense-search')?.value || '', byId('expense-category-filter')?.value || '');
    renderGoals();
    updateBudget();
    updateAssistant();
  }

  function updateAssistant() {
    const expenses = monthExpenses();
    const total = sum(expenses);
    const elapsed = Math.max(1, today.getDate());
    const daysInMonth = new Date(today.getFullYear(), today.getMonth() + 1, 0).getDate();
    const average = total / elapsed;
    const setText = (id, value) => { if (byId(id)) byId(id).textContent = value; };
    setText('assistant-average', egp.format(average));
    setText('assistant-projection', egp.format(average * daysInMonth));
    setText('assistant-remaining', egp.format(Math.max(0, state.budget - total)));
    const currentCategory = categoriesSummary(expenses);
    const previousCategory = categoriesSummary(state.expenses.filter((item) => monthOf(item.date) === previousMonth));
    const previousTotals = new Map(previousCategory.map((item) => [item.name, item.value]));
    const insights = [];
    if (currentCategory.length && total) {
      const top = currentCategory[0];
      insights.push(`تصنيف ${top.name} هو الأعلى هذا الشهر ويمثل ${Math.round(top.value / total * 100)}% من مصروفاتك.`);
    }
    const increase = currentCategory.find((item) => (previousTotals.get(item.name) || 0) > 0 && item.value > previousTotals.get(item.name));
    if (increase) {
      const percent = Math.round((increase.value - previousTotals.get(increase.name)) / previousTotals.get(increase.name) * 100);
      insights.push(`مصروفات ${increase.name} زادت ${percent}% مقارنة بالشهر السابق في بيانات العرض.`);
    }
    insights.push(`متوسط الإنفاق اليومي حتى الآن ${egp.format(average)}.`);
    if (state.budget > 0) insights.push(`المتبقي من ميزانيتك ${egp.format(Math.max(0, state.budget - total))}.`);
    const repeated = new Map();
    expenses.forEach((item) => repeated.set(item.title, (repeated.get(item.title) || 0) + 1));
    const repeatedNames = [...repeated].filter(([, count]) => count > 1).map(([name]) => name);
    if (repeatedNames.length) insights.push(`أسماء مصروفات متكررة هذا الشهر: ${repeatedNames.join('، ')}. راجعها إن رغبت.`);
    if (byId('insights-list')) byId('insights-list').innerHTML = insights.map((text, index) => `<div class="insight-row"><span class="insight-index">${String(index + 1).padStart(2, '0')}</span><p>${escapeHtml(text)}</p></div>`).join('');
    const increases = currentCategory.filter((item) => (previousTotals.get(item.name) || 0) > 0 && item.value > previousTotals.get(item.name));
    if (byId('anomaly-list')) byId('anomaly-list').innerHTML = increases.length ? `<div class="category-increase-list">${increases.map((item) => `<div class="category-increase"><span>${escapeHtml(item.name)}</span><b>+${Math.round((item.value - previousTotals.get(item.name)) / previousTotals.get(item.name) * 100)}%</b><small>${egp.format(item.value)} هذا الشهر</small></div>`).join('')}</div>` : '<div class="empty-state compact">لا توجد زيادة قابلة للمقارنة أو لا توجد بيانات سابقة.</div>';
  }

  function setView(view) {
    document.querySelectorAll('.demo-view').forEach((section) => section.classList.toggle('active', section.dataset.view === view));
    document.querySelectorAll('[data-demo-view]').forEach((button) => button.classList.toggle('active', button.dataset.demoView === view));
    const labels = { dashboard: 'لوحة التحكم', income: 'إدارة الدخل', expense: 'إدارة المصروفات', budget: 'الميزانية الشهرية', goals: 'أهداف الادخار', reports: 'التقارير والتحليلات', assistant: 'المساعد المالي الذكي' };
    if (byId('page-title')) byId('page-title').textContent = labels[view] || labels.dashboard;
    document.getElementById('sidebar')?.classList.remove('open');
    if (view === 'reports' || view === 'assistant') updateReports();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function openEntry(kind) {
    const dialog = byId('entry-dialog');
    byId('entry-kind').value = kind;
    byId('entry-title').textContent = kind === 'income' ? 'إضافة مصدر دخل' : 'إضافة مصروف';
    byId('entry-category').innerHTML = (kind === 'income' ? incomeCategories : expenseCategories)
      .map((category) => `<option value="${escapeHtml(category)}">${escapeHtml(category)}</option>`).join('');
    byId('income-type-wrap').classList.toggle('hidden', kind !== 'income');
    byId('payment-wrap').classList.toggle('hidden', kind !== 'expense');
    byId('entry-form').reset();
    byId('entry-date').value = dateString(new Date());
    dialog.showModal();
  }

  document.querySelectorAll('[data-demo-view]').forEach((button) => button.addEventListener('click', () => setView(button.dataset.demoView)));
  document.querySelectorAll('[data-open-entry]').forEach((button) => button.addEventListener('click', () => openEntry(button.dataset.openEntry)));
  document.querySelectorAll('[data-close-dialog]').forEach((button) => button.addEventListener('click', () => button.closest('dialog').close()));
  document.querySelectorAll('[data-theme-toggle]').forEach((button) => button.addEventListener('click', () => {
    const root = document.documentElement;
    root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem('mizanati-theme', root.dataset.theme); } catch { notify('تعذر حفظ خيار المظهر.', 'warning'); }
    updateReports();
  }));
  document.querySelectorAll('[data-menu-toggle]').forEach((button) => button.addEventListener('click', () => document.getElementById('sidebar')?.classList.toggle('open')));
  byId('entry-form')?.addEventListener('submit', (event) => {
    event.preventDefault();
    const kind = byId('entry-kind').value;
    const amount = Number(byId('entry-amount').value);
    if (!Number.isFinite(amount) || amount <= 0) {
      notify('أدخل مبلغًا أكبر من صفر.', 'error');
      return;
    }
    const item = {
      id: crypto.randomUUID?.() || String(Date.now()),
      title: byId('entry-name').value.trim(),
      amount,
      category: byId('entry-category').value,
      date: byId('entry-date').value,
      detail: kind === 'income' ? byId('income-type').value : byId('payment-method').value,
      note: byId('entry-note').value.trim(),
    };
    if (!item.title || !item.date) {
      notify('أكمل اسم العملية والتاريخ.', 'error');
      return;
    }
    const target = kind === 'income' ? state.incomes : state.expenses;
    target.push(item);
    if (!persist()) {
      target.pop();
      return;
    }
    byId('entry-dialog').close();
    updateReports();
    notify(kind === 'income' ? 'تم تسجيل الدخل في بيانات العرض.' : 'تم تسجيل المصروف في بيانات العرض.');
  });
  document.addEventListener('click', (event) => {
    const deleteButton = event.target.closest('[data-delete-kind]');
    if (deleteButton) {
      const kind = deleteButton.dataset.deleteKind;
      const target = kind === 'income' ? state.incomes : state.expenses;
      const index = target.findIndex((item) => String(item.id) === deleteButton.dataset.deleteId);
      if (index >= 0 && window.confirm('حذف هذه العملية من بيانات العرض؟')) {
        const [removed] = target.splice(index, 1);
        if (!persist()) target.splice(index, 0, removed);
        updateReports();
        notify('تم حذف العملية من العرض.');
      }
    }
    const contribute = event.target.closest('[data-contribute]');
    if (contribute) {
      byId('contribution-id').value = contribute.dataset.contribute;
      byId('contribution-date').value = dateString(new Date());
      byId('contribution-form').reset();
      byId('contribution-id').value = contribute.dataset.contribute;
      byId('contribution-dialog').showModal();
    }
    if (event.target.closest('#empty-add-goal')) byId('goal-dialog').showModal();
  });
  byId('expense-search')?.addEventListener('input', () => renderTable('expense', byId('expense-search').value, byId('expense-category-filter').value));
  byId('expense-category-filter')?.addEventListener('change', () => renderTable('expense', byId('expense-search').value, byId('expense-category-filter').value));
  byId('budget-form')?.addEventListener('submit', (event) => {
    event.preventDefault();
    const value = Number(byId('budget-input').value);
    if (!Number.isFinite(value) || value < 0) {
      notify('أدخل مبلغ ميزانية صحيحًا.', 'error');
      return;
    }
    const previous = state.budget;
    state.budget = value;
    if (!persist()) state.budget = previous;
    updateReports();
    notify('تم حفظ ميزانية العرض في متصفحك.');
  });
  byId('add-goal')?.addEventListener('click', () => byId('goal-dialog').showModal());
  byId('goal-form')?.addEventListener('submit', (event) => {
    event.preventDefault();
    const target = Number(byId('goal-target').value);
    const name = byId('goal-name').value.trim();
    if (!name || !Number.isFinite(target) || target <= 0) {
      notify('أدخل اسم الهدف ومبلغًا مستهدفًا صحيحًا.', 'error');
      return;
    }
    state.goals.push({ id: crypto.randomUUID?.() || String(Date.now()), name, target, saved: 0, date: byId('goal-date').value, contributions: [] });
    if (!persist()) state.goals.pop();
    else {
      byId('goal-dialog').close();
      updateReports();
      notify('تم إنشاء هدف الادخار.');
    }
  });
  byId('contribution-form')?.addEventListener('submit', (event) => {
    event.preventDefault();
    const goal = state.goals.find((item) => String(item.id) === byId('contribution-id').value);
    const amount = Number(byId('contribution-amount').value);
    if (!goal || !Number.isFinite(amount) || amount <= 0) {
      notify('اختر هدفًا وأدخل مبلغ ادخار صحيحًا.', 'error');
      return;
    }
    goal.saved = Number(goal.saved) + amount;
    goal.contributions.push({ amount, date: byId('contribution-date').value });
    if (!persist()) {
      goal.saved -= amount;
      goal.contributions.pop();
    } else {
      byId('contribution-dialog').close();
      updateReports();
      notify(goal.saved >= goal.target ? 'تهانينا! وصلت إلى هدفك.' : 'تم تسجيل مساهمة الادخار.');
    }
  });
  byId('export-csv')?.addEventListener('click', () => {
    const lines = [['العملية', 'النوع', 'التصنيف', 'المبلغ', 'التاريخ']];
    [...state.incomes.map((item) => ({ ...item, kind: 'دخل' })), ...state.expenses.map((item) => ({ ...item, kind: 'مصروف' }))]
      .sort((a, b) => b.date.localeCompare(a.date))
      .forEach((item) => lines.push([item.title, item.kind, item.category, item.amount, item.date]));
    const csv = '\uFEFF' + lines.map((row) => row.map((field) => {
      let value = String(field ?? '');
      if (/^[=+\-@]/.test(value)) value = `'${value}`;
      return `"${value.replace(/"/g, '""')}"`;
    }).join(',')).join('\r\n');
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    link.download = 'ميزانيتي-عمليات-العرض.csv';
    link.click();
    URL.revokeObjectURL(link.href);
  });
  byId('refresh-insights')?.addEventListener('click', () => {
    updateAssistant();
    notify('أُعيد حساب الاقتراحات من بيانات العرض.');
  });
  const markNotices = () => {
    state.notices.forEach((notice) => { notice.read = true; });
    persist();
    updateBudget();
  };
  byId('demo-notices')?.addEventListener('click', () => {
    const unread = state.notices.filter((notice) => !notice.read);
    if (unread.length) {
      notify(unread.map((notice) => notice.message).join(' '), 'warning');
      markNotices();
    } else {
      notify('لا توجد تنبيهات جديدة.', 'success');
    }
  });
  byId('notification-link')?.addEventListener('click', () => {
    const unread = state.notices.filter((notice) => !notice.read);
    notify(unread.length ? unread.map((notice) => notice.message).join(' ') : 'لا توجد تنبيهات جديدة.', unread.length ? 'warning' : 'success');
    markNotices();
  });
  window.addEventListener('resize', () => {
    window.clearTimeout(window.__mizanatiResize);
    window.__mizanatiResize = window.setTimeout(updateReports, 120);
  });
  try {
    const theme = localStorage.getItem('mizanati-theme');
    if (theme === 'dark' || theme === 'light') document.documentElement.dataset.theme = theme;
  } catch {
    notify('تعذر قراءة تفضيل المظهر المحفوظ؛ استُخدم المظهر الافتراضي.', 'warning');
  }
  updateReports();
  persist();
})();
