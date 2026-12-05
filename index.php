<?php
require_once __DIR__ . '/config/helpers.php';
$user = requireLogin();
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars(COMPANY_NAME) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background: radial-gradient(circle at top right, #102a5c, #061229 60%, #030917); }
        .glass { background: rgba(255, 255, 255, 0.06); backdrop-filter: blur(16px); border: 1px solid rgba(251, 191, 36, 0.22); }
        .gold-btn { background: linear-gradient(135deg, #f59e0b, #fbbf24); color: #090d16; }
    </style>
</head>
<body class="min-h-screen text-slate-100 pb-16">

    <!-- স্টিকি টপ হেডার (শুধু + জমা ও খরচ বাটনসহ) -->
    <header class="sticky top-0 z-40 bg-[#061229]/90 backdrop-blur-xl border-b border-amber-400/25 px-4 py-3">
        <div class="max-w-7xl mx-auto flex items-center justify-between gap-3">
            <div>
                <h1 class="text-base sm:text-lg font-extrabold text-amber-400 tracking-tight"><?= htmlspecialchars(COMPANY_NAME) ?></h1>
                <p class="text-[11px] text-slate-300">স্বাগতম, <?= htmlspecialchars($user['name']) ?> (<?= strtoupper($user['role']) ?>)</p>
            </div>
            <div class="flex items-center gap-2">
                <button onclick="openTxModal('cash_in', 'Others')" class="px-3.5 py-2 rounded-xl gold-btn font-bold text-xs sm:text-sm shadow-lg hover:scale-[1.02] transition">+ জমা (Cash In)</button>
                <button onclick="openTxModal('expense', 'Others')" class="px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-bold text-xs sm:text-sm shadow-lg transition">- খরচ (Expense)</button>
                <a href="logout.php" class="px-2.5 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-xs text-slate-300">লগআউট</a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 pt-5 space-y-6">

        <!-- অ্যাকাউন্ট ও ওয়ালেট ব্যালেন্স কার্ড -->
        <section>
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold text-amber-300 uppercase tracking-wider">অ্যাকাউন্ট ও ওয়ালেট ব্যালেন্স</h2>
                <?php if ($user['role'] === 'admin'): ?>
                <button onclick="openModal('accountModal')" class="text-xs px-3 py-1.5 rounded-lg bg-amber-400/15 text-amber-300 border border-amber-400/30 hover:bg-amber-400/25">+ নতুন অ্যাকাউন্ট</button>
                <?php endif; ?>
            </div>
            <div id="accountsGrid" class="grid grid-cols-1 sm:grid-cols-3 gap-4"></div>
        </section>

        <!-- কুইক মডাল অ্যাকশন বাটন -->
        <section class="grid grid-cols-2 sm:grid-cols-5 gap-3">
            <button onclick="openTxModal('cash_in', 'Ticket')" class="glass p-3.5 rounded-2xl text-left hover:border-amber-400 transition">
                <div class="text-amber-400 font-bold text-sm">✈️ টিকিট বিক্রি</div>
                <div class="text-[11px] text-slate-300 mt-0.5">PNR ও ফ্লাইট এন্ট্রি</div>
            </button>
            <button onclick="openTxModal('cash_in', 'Cargo')" class="glass p-3.5 rounded-2xl text-left hover:border-amber-400 transition">
                <div class="text-amber-400 font-bold text-sm">📦 কার্গো বুকিং</div>
                <div class="text-[11px] text-slate-300 mt-0.5">CRG ও BAG সিরিয়াল</div>
            </button>
            <button onclick="openTxModal('cash_in', 'Remittance')" class="glass p-3.5 rounded-2xl text-left hover:border-amber-400 transition">
                <div class="text-amber-400 font-bold text-sm">💱 রেমিট্যান্স</div>
                <div class="text-[11px] text-slate-300 mt-0.5">SAR → BDT ক্যালকুলেটর</div>
            </button>
            <button onclick="openTxModal('cash_in', 'Due_Collection')" class="glass p-3.5 rounded-2xl text-left hover:border-amber-400 transition">
                <div class="text-emerald-400 font-bold text-sm">💰 বাকি আদায়</div>
                <div class="text-[11px] text-slate-300 mt-0.5">কাস্টমার কিস্তি জমা</div>
            </button>
            <button onclick="openModal('supplierModal')" class="glass p-3.5 rounded-2xl text-left hover:border-amber-400 transition">
                <div class="text-sky-300 font-bold text-sm">🏢 সাপ্লায়ার সেটআপ</div>
                <div class="text-[11px] text-slate-300 mt-0.5">পোর্টাল ও বকেয়া ম্যানেজ</div>
            </button>
        </section>

        <!-- ফিল্টার ও লেনদেন লেজার -->
        <section class="glass rounded-2xl p-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                <h2 class="text-sm font-bold text-amber-300">সাম্প্রতিক লেনদেন ও ভাউচার লেজার</h2>
                <div class="flex flex-wrap gap-2">
                    <input type="text" id="searchInput" oninput="renderTables()" placeholder="নাম, ফোন, VCH বা CUST আইডি..." class="px-3 py-1.5 rounded-xl bg-slate-950/70 border border-white/15 text-xs outline-none focus:border-amber-400">
                    <select id="sectorFilter" onchange="renderTables()" class="px-3 py-1.5 rounded-xl bg-slate-950/70 border border-white/15 text-xs outline-none">
                        <option value="">সব সেক্টর</option>
                        <option value="Ticket">Ticket</option>
                        <option value="Cargo">Cargo</option>
                        <option value="Remittance">Remittance</option>
                        <option value="Due_Collection">Due Collection</option>
                        <option value="Others">Others</option>
                    </select>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="text-amber-300 border-b border-white/10">
                        <tr>
                            <th class="py-2.5 px-2">ভাউচার / তারিখ</th>
                            <th class="py-2.5 px-2">কাস্টমার / সাপ্লায়ার</th>
                            <th class="py-2.5 px-2">সেক্টর</th>
                            <th class="py-2.5 px-2">অ্যাকাউন্ট</th>
                            <th class="py-2.5 px-2 text-right">মোট / জমা</th>
                            <th class="py-2.5 px-2 text-right">বাকি (Due)</th>
                            <th class="py-2.5 px-2 text-center">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody id="txTableBody" class="divide-y divide-white/10"></tbody>
                </table>
            </div>
        </section>

        <!-- কাস্টমার CRM ও বকেয়া তালিকা -->
        <section class="glass rounded-2xl p-4">
            <h2 class="text-sm font-bold text-amber-300 mb-3">কাস্টমার তালিকা ও ১-ক্লিক WhatsApp CRM</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="text-amber-300 border-b border-white/10">
                        <tr>
                            <th class="py-2 px-2">Customer ID</th>
                            <th class="py-2 px-2">নাম</th>
                            <th class="py-2 px-2">মোবাইল</th>
                            <th class="py-2 px-2">সেক্টর</th>
                            <th class="py-2 px-2 text-right">মোট বাকি (Due)</th>
                            <th class="py-2 px-2 text-center">WhatsApp</th>
                        </tr>
                    </thead>
                    <tbody id="custTableBody" class="divide-y divide-white/10"></tbody>
                </table>
            </div>
        </section>

        <!-- অডিট লগ -->
        <section class="glass rounded-2xl p-4">
            <h2 class="text-sm font-bold text-amber-300 mb-2">সিকিউরিটি অডিট লগ</h2>
            <div id="auditList" class="space-y-1.5 text-xs text-slate-300 max-h-40 overflow-y-auto"></div>
        </section>

    </main>

    <!-- পপআপ মডাল ১: জমা / খরচ / টিকিট / কার্গো / রেমিট্যান্স এন্ট্রি -->
    <div id="txModal" class="fixed inset-0 z-50 hidden bg-black/75 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto">
        <div class="bg-[#0b1c3d] border border-amber-400/40 rounded-2xl w-full max-w-lg p-6 shadow-2xl my-auto">
            <div class="flex justify-between items-center border-b border-white/10 pb-3 mb-4">
                <h3 id="txModalTitle" class="font-bold text-amber-400 text-base">নতুন লেনদেন</h3>
                <button onclick="closeModal('txModal')" class="text-slate-400 hover:text-white text-lg">✕</button>
            </div>
            <form id="txForm" enctype="multipart/form-data" class="space-y-3 text-xs">
                <input type="hidden" name="action" value="create_transaction">
                <input type="hidden" name="tx_type" id="tx_type" value="cash_in">

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-300 mb-1">সেক্টর</label>
                        <select name="sector" id="sector" onchange="toggleSectorFields()" class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15">
                            <option value="Ticket">Ticket</option>
                            <option value="Cargo">Cargo</option>
                            <option value="Remittance">Remittance</option>
                            <option value="Due_Collection">Due Collection (বাকি আদায়)</option>
                            <option value="Others">Others</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-300 mb-1">অ্যাকাউন্ট / ওয়ালেট</label>
                        <select name="account_id" id="account_id" required class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15"></select>
                    </div>
                </div>

                <!-- কাস্টমার বা সাপ্লায়ার -->
                <div id="customerFields" class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-300 mb-1">কাস্টমারের নাম</label>
                        <input type="text" name="customer_name" class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15" placeholder="নাম লিখুন">
                    </div>
                    <div>
                        <label class="block text-slate-300 mb-1">মোবাইল নম্বর (ইউনিক ID)</label>
                        <input type="text" name="customer_phone" class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15" placeholder="05XXXXXXXX">
                    </div>
                </div>

                <div id="supplierField" class="hidden">
                    <label class="block text-slate-300 mb-1">সাপ্লায়ার কোম্পানি সিলেক্ট করুন</label>
                    <select name="supplier_id" id="supplier_id" class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15"></select>
                </div>

                <!-- টিকিট ফিল্ড -->
                <div id="ticketFields" class="hidden grid grid-cols-3 gap-2 bg-white/5 p-3 rounded-xl">
                    <input type="text" name="pnr" placeholder="PNR নম্বর" class="p-2 rounded-lg bg-slate-950 border border-white/15">
                    <input type="date" name="flight_date" class="p-2 rounded-lg bg-slate-950 border border-white/15">
                    <input type="text" name="route" placeholder="RUH-DAC" class="p-2 rounded-lg bg-slate-950 border border-white/15">
                </div>

                <!-- কার্গো ফিল্ড -->
                <div id="cargoFields" class="hidden grid grid-cols-3 gap-2 bg-white/5 p-3 rounded-xl">
                    <input type="text" name="destination" placeholder="গন্তব্য (যেমন: Dhaka)" class="p-2 rounded-lg bg-slate-950 border border-white/15">
                    <input type="number" name="total_bags" min="1" value="1" placeholder="বস্তার সংখ্যা" class="p-2 rounded-lg bg-slate-950 border border-white/15">
                    <input type="number" step="0.01" name="total_weight" placeholder="ওজন (KG)" class="p-2 rounded-lg bg-slate-950 border border-white/15">
                </div>

                <!-- রেমিট্যান্স ক্যালকুলেটর -->
                <div id="remitFields" class="hidden space-y-2 bg-white/5 p-3 rounded-xl">
                    <div class="grid grid-cols-3 gap-2">
                        <input type="number" step="0.01" id="remit_sar" name="sar_amount" oninput="calcRemit()" placeholder="SAR পরিমাণ" class="p-2 rounded-lg bg-slate-950 border border-white/15">
                        <input type="number" step="0.01" id="remit_rate" name="exchange_rate" oninput="calcRemit()" placeholder="BDT রেট" class="p-2 rounded-lg bg-slate-950 border border-white/15">
                        <input type="number" step="0.01" id="remit_fee" name="service_charge" oninput="calcRemit()" placeholder="সার্ভিস চার্জ" class="p-2 rounded-lg bg-slate-950 border border-white/15">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <input type="number" step="0.01" id="remit_bdt" name="bdt_amount" readonly placeholder="প্রাপকের BDT" class="p-2 rounded-lg bg-slate-900 border border-amber-400/30 text-amber-300 font-bold">
                        <input type="text" name="receiver_name" placeholder="প্রাপকের নাম (BD)" class="p-2 rounded-lg bg-slate-950 border border-white/15">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-300 mb-1">মোট বিল / টাকা (SAR)</label>
                        <input type="number" step="0.01" name="total_amount" id="total_amount" required class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15 font-bold text-amber-300">
                    </div>
                    <div>
                        <label class="block text-slate-300 mb-1">নগদ জমা / পরিশোধ (SAR)</label>
                        <input type="number" step="0.01" name="paid_amount" id="paid_amount" required class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15 font-bold text-emerald-300">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-300 mb-1">পাসপোর্ট/আকামা ফাইল (ঐচ্ছিক)</label>
                        <input type="file" name="document" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-[11px] text-slate-300">
                    </div>
                    <div>
                        <label class="block text-slate-300 mb-1">নোট / বিবরণ</label>
                        <input type="text" name="note" class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15" placeholder="অতিরিক্ত তথ্য...">
                    </div>
                </div>

                <button type="submit" class="w-full py-3 rounded-xl gold-btn font-bold text-sm shadow-lg">সেভ ও ভাউচার তৈরি করুন</button>
            </form>
        </div>
    </div>

    <!-- পপআপ মডাল ২: নতুন অ্যাকাউন্ট -->
    <div id="accountModal" class="fixed inset-0 z-50 hidden bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-[#0b1c3d] border border-amber-400/40 rounded-2xl w-full max-w-md p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="font-bold text-amber-400">নতুন অ্যাকাউন্ট / ওয়ালেট যোগ করুন</h3>
                <button onclick="closeModal('accountModal')">✕</button>
            </div>
            <form onsubmit="submitSimpleForm(event, 'accountModal')" class="space-y-3 text-xs">
                <input type="hidden" name="action" value="add_account">
                <input type="text" name="account_name" required placeholder="অ্যাকাউন্টের নাম (যেমন: SNB Bank)" class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15">
                <select name="account_type" class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15">
                    <option value="cash">Cash Counter</option>
                    <option value="bank">Bank Account</option>
                    <option value="portal_wallet">Portal Wallet</option>
                </select>
                <input type="number" step="0.01" name="balance" value="0" placeholder="প্রারম্ভিক ব্যালেন্স (SAR)" class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15">
                <button type="submit" class="w-full py-2.5 rounded-xl gold-btn font-bold">অ্যাকাউন্ট সেভ করুন</button>
            </form>
        </div>
    </div>

    <!-- পপআপ মডাল ৩: সাপ্লায়ার সেটআপ -->
    <div id="supplierModal" class="fixed inset-0 z-50 hidden bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-[#0b1c3d] border border-amber-400/40 rounded-2xl w-full max-w-md p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="font-bold text-amber-400">সাপ্লায়ার কোম্পানি সেটআপ</h3>
                <button onclick="closeModal('supplierModal')">✕</button>
            </div>
            <form onsubmit="submitSimpleForm(event, 'supplierModal')" class="space-y-3 text-xs">
                <input type="hidden" name="action" value="add_supplier">
                <input type="text" name="supplier_name" required placeholder="সাপ্লায়ার / পোর্টালের নাম" class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15">
                <select name="sector" class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15">
                    <option value="Ticket">Ticketing Portal</option>
                    <option value="Cargo">Cargo Partner</option>
                    <option value="Remittance">Remittance</option>
                    <option value="Others">Others</option>
                </select>
                <input type="text" name="phone" placeholder="যোগাযোগ নম্বর" class="w-full p-2.5 rounded-xl bg-slate-950 border border-white/15">
                <button type="submit" class="w-full py-2.5 rounded-xl gold-btn font-bold">সাপ্লায়ার সেভ করুন</button>
            </form>
        </div>
    </div>

    <script>
        let appState = { accounts: [], suppliers: [], customers: [], transactions: [], audits: [] };
        const isAdmin = <?= $user['role'] === 'admin' ? 'true' : 'false' ?>;

        function openModal(id) { document.getElementById(id).classList.remove('hidden'); }
        function closeModal(id) { document.getElementById(id).classList.add('hidden'); }

        function openTxModal(type, sector) {
            document.getElementById('txForm').reset();
            document.getElementById('tx_type').value = type;
            document.getElementById('sector').value = sector;
            document.getElementById('txModalTitle').innerText = type === 'cash_in' ? `+ জমা এন্ট্রি (${sector})` : `- খরচ / সাপ্লায়ার পেমেন্ট`;
            document.getElementById('supplierField').classList.toggle('hidden', type !== 'expense');
            toggleSectorFields();
            openModal('txModal');
        }

        function toggleSectorFields() {
            const sec = document.getElementById('sector').value;
            document.getElementById('ticketFields').classList.toggle('hidden', sec !== 'Ticket');
            document.getElementById('cargoFields').classList.toggle('hidden', sec !== 'Cargo');
            document.getElementById('remitFields').classList.toggle('hidden', sec !== 'Remittance');
        }

        function calcRemit() {
            const sar = parseFloat(document.getElementById('remit_sar').value) || 0;
            const rate = parseFloat(document.getElementById('remit_rate').value) || 0;
            const fee = parseFloat(document.getElementById('remit_fee').value) || 0;
            document.getElementById('remit_bdt').value = (sar * rate).toFixed(2);
            const total = (sar + fee).toFixed(2);
            document.getElementById('total_amount').value = total;
            document.getElementById('paid_amount').value = total;
        }

        async function loadDashboard() {
            const res = await fetch('api.php?action=dashboard_data');
            const data = await res.json();
            if (data.status === 'ok') {
                appState = data;
                renderAccounts();
                renderTables();
            }
        }

        function renderAccounts() {
            const grid = document.getElementById('accountsGrid');
            const accSelect = document.getElementById('account_id');
            const supSelect = document.getElementById('supplier_id');

            grid.innerHTML = appState.accounts.map(a => `
                <div class="glass p-4 rounded-2xl">
                    <div class="text-[11px] uppercase text-amber-300">${a.account_type.replace('_', ' ')}</div>
                    <div class="text-sm font-bold mt-0.5">${a.account_name}</div>
                    <div class="text-xl font-extrabold text-white mt-2">${parseFloat(a.balance).toFixed(2)} <span class="text-xs text-amber-400">SAR</span></div>
                </div>
            `).join('');

            accSelect.innerHTML = appState.accounts.map(a => `<option value="${a.id}">${a.account_name} (${a.balance} SAR)</option>`).join('');
            supSelect.innerHTML = `<option value="">-- সাপ্লায়ার নেই --</option>` + appState.suppliers.map(s => `<option value="${s.id}">${s.supplier_name} (Due: ${s.due_balance})</option>`).join('');
        }

        function renderTables() {
            const q = document.getElementById('searchInput').value.toLowerCase();
            const sec = document.getElementById('sectorFilter').value;

            const filteredTx = appState.transactions.filter(t => {
                const matchSec = !sec || t.sector === sec;
                const hay = `${t.voucher_no} ${t.customer_name || ''} ${t.customer_phone || ''} ${t.customer_code || ''} ${t.supplier_name || ''}`.toLowerCase();
                return matchSec && hay.includes(q);
            });

            document.getElementById('txTableBody').innerHTML = filteredTx.map(t => `
                <tr class="hover:bg-white/5">
                    <td class="py-2.5 px-2">
                        <div class="font-bold text-amber-300">${t.voucher_no}</div>
                        <div class="text-[10px] text-slate-400">${t.created_at}</div>
                    </td>
                    <td class="py-2.5 px-2">
                        <div>${t.customer_name || t.supplier_name || 'N/A'}</div>
                        <div class="text-[10px] text-slate-400">${t.customer_code || ''} ${t.customer_phone || ''}</div>
                    </td>
                    <td class="py-2.5 px-2"><span class="px-2 py-0.5 rounded bg-white/10">${t.sector}</span></td>
                    <td class="py-2.5 px-2">${t.account_name}</td>
                    <td class="py-2.5 px-2 text-right font-bold ${t.tx_type === 'cash_in' ? 'text-emerald-400' : 'text-rose-400'}">
                        ${t.tx_type === 'cash_in' ? '+' : '-'}${parseFloat(t.paid_amount).toFixed(2)}
                    </td>
                    <td class="py-2.5 px-2 text-right text-amber-300">${parseFloat(t.due_amount).toFixed(2)}</td>
                    <td class="py-2.5 px-2 text-center space-x-1">
                        <a href="print_voucher.php?id=${t.id}" target="_blank" class="px-2 py-1 rounded bg-amber-400 text-slate-950 font-bold text-[10px]">ভাউচার</a>
                        ${t.cargo_id ? `<a href="print_bag_label.php?cargo_id=${t.cargo_id}" target="_blank" class="px-2 py-1 rounded bg-sky-400 text-slate-950 font-bold text-[10px]">বস্তা লেবেল</a>` : ''}
                        ${isAdmin ? `<button onclick="deleteTx(${t.id})" class="px-2 py-1 rounded bg-rose-600/80 text-white text-[10px]">ডিলিট</button>` : ''}
                    </td>
                </tr>
            `).join('');

            document.getElementById('custTableBody').innerHTML = appState.customers.map(c => {
                const cleanPhone = (c.phone || '').replace(/[^0-9]/g, '');
                return `
                <tr class="hover:bg-white/5">
                    <td class="py-2 px-2 font-bold text-amber-300">${c.customer_code}</td>
                    <td class="py-2 px-2">${c.name}</td>
                    <td class="py-2 px-2">${c.phone}</td>
                    <td class="py-2 px-2">${c.sector}</td>
                    <td class="py-2 px-2 text-right font-bold text-rose-300">${parseFloat(c.due_amount).toFixed(2)} SAR</td>
                    <td class="py-2 px-2 text-center">
                        <a href="https://wa.me/${cleanPhone}" target="_blank" class="px-2.5 py-1 rounded bg-emerald-500 text-white font-bold text-[10px]">WhatsApp চ্যাট</a>
                    </td>
                </tr>`;
            }).join('');

            document.getElementById('auditList').innerHTML = appState.audits.map(a => `
                <div class="border-b border-white/5 pb-1">[${a.created_at}] <strong>${a.user_name || 'System'}</strong>: ${a.action} - ${a.details}</div>
            `).join('');
        }

        document.getElementById('txForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            const res = await fetch('api.php', { method: 'POST', body: fd });
            const data = await res.json();
            if (data.status === 'ok') {
                closeModal('txModal');
                await loadDashboard();
                window.open(`print_voucher.php?id=${data.tx_id}`, '_blank');
            } else {
                alert(data.message);
            }
        });

        async function submitSimpleForm(e, modalId) {
            e.preventDefault();
            const fd = new FormData(e.target);
            const res = await fetch('api.php', { method: 'POST', body: fd });
            const data = await res.json();
            if (data.status === 'ok') {
                closeModal(modalId);
                e.target.reset();
                loadDashboard();
            } else {
                alert(data.message);
            }
        }

        async function deleteTx(id) {
            if (!confirm('আপনি কি নিশ্চিতভাবে এই লেনদেনটি মুছে ফেলতে চান?')) return;
            const fd = new FormData();
            fd.append('action', 'delete_transaction');
            fd.append('id', id);
            const res = await fetch('api.php', { method: 'POST', body: fd });
            const data = await res.json();
            alert(data.message);
            if (data.status === 'ok') loadDashboard();
        }

        loadDashboard();
    </script>
</body>
</html>
