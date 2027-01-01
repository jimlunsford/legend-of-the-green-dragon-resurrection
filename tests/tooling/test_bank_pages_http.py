"""The bank and Dag (maintenance task 59; docs/UI-DESIGN-SPEC.md, "The bank" and "Dag"), played over HTTP as a player plays them.

- The bank on one page, in every state of the purse and the account and under each host setting; when the bank pays.
- Each press to the gold piece, the page after it and a second press from there; a press that could not be made.
- Send Gold: who is found, every limit on the form and between the row and the press, both accounts, the mail and the log.
- Dag: who is wanted, the form, part of a name, each of his refusals, what a bounty costs.
- A form sent twice acts once; another player's, another row's and an old form change nothing; an account that changed says so.
- Every line of 1.1.2's bank and of Dag's three pages, by name, and a host's own older template and the safe frame.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. test_shop_pages_http.py's readers
read the answer at the top.
"""
import html
import json
import re
import subprocess
import threading
import time
import unittest

import test_fight_page_http as fights
import test_shop_pages_http as shops
import test_village_page_http as village
from php_runtime import PHP_STRICT, php_output

ROOT = fights.ROOT
said, plain = fights.said, fights.plain
answer = shops.answer


def ahead():
    """A day from now, as the game stores a time: somebody who is still here, or still engaged, whatever the year."""
    return time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time() + 86400))


FIXTURE = 'resurrectionbankfixture'
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Bank Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	if ($hook==='dagnav' && getsetting('fixture_bank_does','')==='leads') addnav('The Fixture\'s Corner','runmodule.php?module=NAME');
	return $args;
}
"""
BANK, DAG = 'Ye Olde Bank', "Dag Durnick's Table"
SETTINGS = dict(allowgoldtransfer=1, borrowperlevel=20, transferperlevel=25, maxtransferout=25, transferreceive=3, mintransferlev=3,
                maxgoldforinterest=100000, fightsforinterest=4, mininterest=1, maxinterest=10, pvpimmunity=5, pvpminexp=1500, LOGINTIMEOUT=900)
DAG_SETTINGS = dict(bountymin=50, bountymax=200, bountylevel=3, bountyfee=10, maxbounties=5)
PAYS = 'Gold in the bank is safe when you die. It earns interest each new day, if you had 4 forest fights or fewer left.'
TRANSFER_SUBJECT = '`^You have received a money transfer!`0'
HISTORICAL = 'historical-source-1.1.2'
# What 1.1.2's two pages printed that is no line of the game's story: headings, labels, buttons and the wanted list's columns,
# and what each became.
LABELS = {
    'bank.php': {'Ye Olde Bank': 'the title', 'Transfer Money:': 'the title "Send Gold"', 'Confirm Transfer:': 'the title "Send Gold"',
                 'Transfer Completion': 'the headline over the answer', 'Transfer how much:': '"How much"', 'To:': '"To"',
                 'Preview Transfer': '"Next"', 'Complete Transfer': '"Send 100" on the row', 'Deposit how much?': '"Or an amount"',
                 'Pay off how much?': '"Or an amount"', 'Deposit': '"Deposit"', 'Withdraw': '"Withdraw"', 'Borrow': '"Borrow"',
                 'Transfer \x01 to \x01.': 'the row, under "Who gets the 100 gold?"', 'Transfer \x01 to': 'the rows, under "Who gets the 100 gold?"',
                 # The branch 1.1.2 could not reach (its condition is the refusal above it, negated), kept in bank.php.
                 'Additionally, you ask to borrow \x01 gold.': 'unreachable', 'You ask to borrow \x01 gold.': 'unreachable',
                 'Elessa looks up your account and informs you that you may only borrow up to \x01 gold.': 'unreachable'},
    'modules/dag/run.php': {"<span style='color: #9900FF'>": "1.1.2's violet wrapper, markup", "Dag Durnick's Table": 'the title', 'The Bounty List': '"Wanted"', 'Amount': 'the bounty beside the name',
                            'Level': 'the line under the name', 'Name': 'the name', 'Location': 'the line under the name', 'Sex': "the player's page",
                            'Alive': 'the line says "in the Shades"', 'Last On': 'the line under the name', 'Online': '"online now"',
                            'Female': "the player's page", 'Male': "the player's page", 'Yes': 'nothing', 'No': '"in the Shades"',
                            'Target:': '"Who"', 'Amount to Place:': '"How much gold"', 'Finalize Contract': '"Set the Bounty"'},
}


def tiles(body):
    return [(plain(words), plain(gold)) for gold, words in re.findall(r'<div><dt>(.*?)</dt><dd>(.*?)</dd></div>',
                                                                      re.sub(r'<dt>(.*?)</dt><dd>(.*?)</dd>', r'<dt>\2</dt><dd>\1</dd>', body), re.S)]


def block(body, name):
    """The words of the one block with this class."""
    found = re.findall(r'<(?:div|p) class="' + name + r'"[^>]*>(.*?)</(?:div|p)>', body, re.S)
    return plain(re.sub(r'<br ?/?>', ' ', ' '.join(found))) if found else ''


def gold_button(body):
    found = re.search(r'<div class="rz-bank-all">.*?<button[^>]*>(.*?)</button>', body, re.S)
    return None if found is None else plain(re.sub(r'<span class="rz-key"[^>]*>[^<]*</span>', '', found[1]))


def box(body):
    """The box: (label, typed value, its buttons as (words, formaction)), or None."""
    found = re.search(r'<form method="POST" action="bank\.php\?op=depositfinish" class="rz-bankform">(.*?)</form>', body, re.S)
    if found is None:
        return None
    label = plain(re.search(r'<label for="bank-amount">(.*?)</label>', found[1])[1])
    typed = html.unescape(re.search(r'<input id="bank-amount" name="amount" inputmode="numeric" autocomplete="off" value="([^"]*)">', found[1])[1])
    buttons = [(plain(words), html.unescape(action or '')) for action, words in re.findall(r'<button type="submit" class="button" data-rz-once(?: formaction="([^"]+)")?>(.*?)</button>', found[1])]
    return label, typed, buttons


def links(body):
    found = re.search(r'<ul class="rz-also rz-also-two">(.*?)</ul>', body, re.S)
    if found is None:
        return []
    return [(plain(re.sub(r'<span class="rz-key"[^>]*>[^<]*</span>', '', words)), html.unescape(href), key)
            for href, key, words in re.findall(r'<a href="([^"]+)"(?: accesskey="([A-Z])" aria-keyshortcuts="[A-Z]")?>(.*?)</a>', found[1], re.S)]


def people(body):
    """Each player's row: name, line, what stands at its end, link and chip."""
    found = []
    for classes, inner in re.findall(r'<li class="(rz-who[^"]*)">(.*?)</li>', body, re.S):
        name = plain(re.search(r'<span class="rz-who-name"><b>(.*?)</b>', inner, re.S)[1])
        line = plain(re.search(r'<small>(.*?)</small>', inner, re.S)[1]) if '<small><span>' in inner else ''
        chip = re.search(r'<span class="rz-chip">(.*?)</span>', inner)
        link = re.search(r'<a class="rz-who-text" href="([^"]+)">', inner)
        button = re.search(r'<button type="submit" class="button" data-rz-once aria-label="([^"]*)">(.*?)</button>', inner, re.S)
        you = '<span class="rz-you">' in inner
        found.append({'classes': classes.split(), 'name': name, 'line': line, 'chip': plain(chip[1]) if chip else None,
                      'link': html.unescape(link[1]) if link else None, 'you': you,
                      'button': plain(button[2]) if button else None, 'label': html.unescape(button[1]) if button else None,
                      'fields': dict((key, html.unescape(value)) for key, value in re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)">', inner)),
                      'address': html.unescape(re.search(r'<form method="POST" action="([^"]+)">', inner)[1]) if button else None})
    return found


def way_out(body):
    """(where it leads, its words) of the way out beside the title, or None."""
    found = re.search(r'<a class="rz-wayout" href="([^"]+)"[^>]*>.*?<span class="rz-wayout-label">(.*?)</span></a>', body, re.S)
    return None if found is None else (re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(found[1])), plain(found[2]))


class BankPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'show', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    template = village.VillagePageHttpTests.__dict__['template']
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.second = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.second.open('x') as file:
            file.write(MODULE.replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,'dagnav',?,100,'')", [FIXTURE, FIXTURE + '_dohook'])
        cls.kept_bounties = cls.query('SELECT * FROM bounty')
        cls.query('DELETE FROM bounty')

    @classmethod
    def tearDownClass(cls):
        try:
            for row in cls.kept_bounties:
                cls.query('INSERT INTO bounty (' + ','.join(row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))
            cls.second.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', ['dag', FIXTURE])
        for name, value in SETTINGS.items():
            self.setting(name, value)
        self.query("DELETE FROM module_settings WHERE modulename='dag'")
        for name, value in DAG_SETTINGS.items():
            self.query("INSERT INTO module_settings (modulename,setting,value) VALUES ('dag',?,?)", [name, str(value)])
        self.setting('fixture_bank_does', '')
        self.mail_from = int(self.query('SELECT COALESCE(MAX(messageid),0) AS m FROM mail')[0]['m'])

    def tearDown(self):
        ids = ','.join(str(i) for i in self.made) or '0'
        self.query(f'DELETE FROM bounty WHERE target IN ({ids}) OR setter IN ({ids})')
        self.query('DELETE FROM mail WHERE messageid>?', [self.mail_from])
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def customer(self, login, **fields):
        values = dict(gold=1000, goldinbank=200, level=8, dragonkills=0, experience=5000, amountouttoday=0, transferredtoday=0)
        client = self.player(login, **{**values, **fields})
        return client

    def neighbour(self, login, name, level=9, race='Elf', **fields):
        """Another account to send gold to or to set a bounty on."""
        acctid = self.account(login)
        self.put(acctid, **{'name': name, 'level': level, 'race': race, 'location': 'Degolburg', 'age': 20, 'experience': 5000, 'alive': 1, **fields})
        return acctid

    def money(self, client):
        row = self.row(client)
        return int(row['gold']), int(row['goldinbank'])

    def account_row(self, acctid):
        return self.query('SELECT gold,goldinbank,transferredtoday,amountouttoday FROM accounts WHERE acctid=?', [acctid])[0]

    def logs(self, client):
        return [row['message'] for row in self.query('SELECT message FROM debuglog WHERE actor=? ORDER BY id', [client.acctid])]

    def mails(self, acctid):
        return [(row['subject'], row['body']) for row in self.query('SELECT subject,body FROM mail WHERE msgto=? AND messageid>? ORDER BY messageid', [acctid, self.mail_from])]

    def quota_spent(self, client):
        self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('dag','bounties',?,'5') ON DUPLICATE KEY UPDATE value='5'", [client.acctid])

    def bounty(self, target, amount, setter=0, when='2020-01-01 00:00:00', status=0):
        self.query('INSERT INTO bounty (amount,target,setter,setdate,status) VALUES (?,?,?,?,?)', [amount, target, setter, when, status])

    def bounties(self, target):
        return [(int(row['amount']), int(row['setter']), int(row['status'])) for row in self.query('SELECT amount,setter,status FROM bounty WHERE target=? ORDER BY bountyid', [target])]

    def form(self, body, address):
        """(its address, its fields) of the page's one form that posts there."""
        found = [(html.unescape(action), dict((key, html.unescape(value)) for key, value in re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', part)))
                 for action, part in re.findall(r'<form method="POST" action="([^"]+)"[^>]*>(.*?)</form>', body, re.S) if html.unescape(action) == address]
        self.assertEqual(1, len(found), address + ': ' + said(body)[:900])
        return found[0]

    def bank(self, client):
        return self.show(client, 'bank.php', BANK)

    def press_all(self, client, body, title=BANK):
        address, fields = self.form(body, 'bank.php?op=depositall')
        return self.page(client.request(address, fields), 200, title)

    def press_box(self, client, body, amount, withdraw=False, title=BANK):
        _, fields = self.form(body, 'bank.php?op=depositfinish')
        address = 'bank.php?op=withdrawfinish' if withdraw else 'bank.php?op=depositfinish'
        return self.page(client.request(address, {**fields, 'amount': amount}), 200, title)

    def loan(self, client, amount, title='Take Out a Loan', answered=None):
        body = self.show(client, 'bank.php?op=borrow', title)
        address, fields = self.form(body, 'bank.php?op=withdrawfinish')
        return self.page(client.request(address, {**fields, 'amount': amount}), 200, answered or BANK)

    def search(self, client, to, amount):
        self.allow(client.acctid, 'bank.php?op=transfer2')
        return self.page(client.request('bank.php?op=transfer2', {'to': to, 'amount': amount}), 200, 'Send Gold')

    def table(self, client, address='runmodule.php?module=dag'):
        return self.show(client, address, DAG)

    def set_bounty(self, client, who, amount, status=200):
        body = self.table(client)
        address, fields = self.form(body, 'runmodule.php?module=dag&op=finalize')
        return self.page(client.request(address, {**fields, 'contractname': who, 'amount': amount}), status, DAG)

    def refused(self, answer_, title, label, address, words):
        """A refused press with a reason: the small page, 409, the words and one button."""
        status, _, body = answer_
        self.assertEqual(409, status, said(body)[:600])
        self.assertIn('<div class="rz-small">', body)
        self.assertEqual([title], [html.unescape(name) for name in re.findall(r'<h1[^>]*>([^<]*)</h1>', body)])
        ways = re.findall(r'<a [^>]*href="([^"]+)"[^>]*class="button rz-button-primary">([^<]*)</a>', body)
        self.assertEqual([label], [html.unescape(name) for _, name in ways], said(body))
        self.assertRegex(html.unescape(ways[0][0]), r'\A' + re.escape(address) + r'(?:[?&]c=[0-9-]+)?\Z')
        self.assertIn(words, said(body))

    def expired(self, answer_):
        status, _, body = answer_
        self.assertEqual(409, status, said(body)[:600])
        self.assertIn('That action has expired. Nothing was changed.', said(body))

    def at_once(self, client, address, fields):
        """Two presses together: one acts, the other gets its page with a 409."""
        answers = []
        threads = [threading.Thread(target=lambda: answers.append(client.request(address, fields))) for _ in range(2)]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(60)
        self.assertEqual([200, 409], sorted(status for status, _, _ in answers))
        first, second = sorted(answers, key=lambda found: found[0])
        self.assertEqual(answer(first[2])[0], answer(second[2])[0])
        return first[2]

    # The bank --------------------------------------------------------------------------------------------------------

    def test_the_bank_with_gold_in_both_places_in_one_in_neither_and_in_debt(self):
        client = self.customer('Purse', goldinbank=3741, gold=1457)
        states = [
            ((1457, 3741), [('In the bank', '3,741 gold'), ('On you', '1,457 gold')], 'Deposit It All 1,457 gold'),
            ((1457, 0), [('In the bank', '0 gold'), ('On you', '1,457 gold')], 'Deposit It All 1,457 gold'),
            ((0, 3741), [('In the bank', '3,741 gold'), ('On you', '0 gold')], None),
            ((0, 0), [('In the bank', '0 gold'), ('On you', '0 gold')], None),
            ((500, -100), [('You owe', '100 gold'), ('On you', '500 gold')], 'Pay Off the Debt 100 gold'),
            ((30, -1100), [('You owe', '1,100 gold'), ('On you', '30 gold')], 'Pay What You Have 30 gold'),
            ((100, -100), [('You owe', '100 gold'), ('On you', '100 gold')], 'Pay Off the Debt 100 gold'),
            ((0, -100), [('You owe', '100 gold'), ('On you', '0 gold')], None),
        ]
        for (gold, bank), shown, button in states:
            with self.subTest(gold=gold, bank=bank):
                self.put(client.acctid, gold=gold, goldinbank=bank)
                body = self.bank(client)
                debt = bank < 0
                self.assertEqual(shown, tiles(body))
                self.assertEqual(button, gold_button(body))
                label, typed, buttons = box(body)
                self.assertEqual(('Or an amount', ''), (label, typed))
                self.assertEqual([('Pay', '')] if debt else [('Deposit', ''), ('Withdraw', 'bank.php?op=withdrawfinish')], buttons)
                self.assertEqual('Enter 0 or nothing to deposit it all' if debt else 'Enter 0 or nothing to deposit it all \u00b7 Enter 0 or nothing to withdraw it all',
                                 block(body, 'rz-hint rz-bankhint'))
                self.assertEqual(['Send Gold to a Player', 'Borrow More' if debt else 'Take Out a Loan'], [words for words, _, _ in links(body)])
                self.assertEqual(['bank.php?op=transfer', 'bank.php?op=borrow'], [href for _, href, _ in links(body)])
                self.assertEqual(['M', 'L'], [key for _, _, key in links(body)])
                self.assertEqual('Your debt grows with interest each new day.' if debt else PAYS, block(body, 'rz-bankpays'))
                story = block(body, 'rz-shop-story')
                self.assertIn('As you approach the pair of impressive carved rock crystal doors', story)
                self.assertIn(f'You have a debt of {-bank} gold' if debt else f'You have {bank} gold in our prestigious bank', story)
                self.assertIn(f'you calculate that you currently have {gold} gold on hand.', story)
                self.assertEqual(not debt, 'How much would you like to withdraw' in story)
                self.assertNotRegex(body[body.index('class="rz-shop-story"'):body.index('</main>')], r"class='col")
                self.assertEqual(('village.php', 'Degolburg'), way_out(body))
                self.assertNotIn('id="rz-nav"', body)
                self.assertNotIn('<table', body[body.index('<h1'):body.index('</main>')])
                # The order: the tiles, the gold button, the box, the links, when it pays, the story.
                main = body[body.index('<h1'):]
                order = [main.index(part) for part in ['rz-facts', 'rz-bankform', 'rz-also-two', 'rz-bankpays', 'rz-shop-story']]
                self.assertEqual(sorted(order), order)
        self.put(client.acctid, gold=5, goldinbank=0)
        body = self.bank(client)
        self.assertRegex(body, r'<button class="button rz-button-primary" data-rz-key="D" aria-keyshortcuts="D" data-rz-once>')
        self.assertNotRegex(body, r'accesskey="W"|op=withdraw"|op=deposit"')

    def test_each_host_setting_at_0(self):
        client = self.customer('Zeros', goldinbank=100)
        for name, value, check in [
            ('borrowperlevel', 0, lambda body: self.assertEqual(['Send Gold to a Player'], [words for words, _, _ in links(body)])),
            ('allowgoldtransfer', 0, lambda body: self.assertEqual(['Take Out a Loan'], [words for words, _, _ in links(body)])),
            ('fightsforinterest', 0, lambda body: self.assertEqual('Gold in the bank is safe when you die. It earns interest each new day, if you had no forest fights left.', block(body, 'rz-bankpays'))),
            ('fightsforinterest', 1, lambda body: self.assertEqual('Gold in the bank is safe when you die. It earns interest each new day, if you had 1 forest fight or none left.', block(body, 'rz-bankpays'))),
            ('maxgoldforinterest', 0, lambda body: self.assertEqual(PAYS, block(body, 'rz-bankpays'))),
            ('maxinterest', 0, lambda body: self.assertEqual('Gold in the bank is safe when you die.', block(body, 'rz-bankpays'))),
            ('mintransferlev', 0, lambda body: self.assertEqual(['Send Gold to a Player', 'Take Out a Loan'], [words for words, _, _ in links(body)])),
        ]:
            with self.subTest(setting=name, value=value):
                for reset, normal in SETTINGS.items():
                    self.setting(reset, normal)
                self.setting(name, value)
                check(self.bank(client))
        for name, value in SETTINGS.items():
            self.setting(name, value)
        self.neighbour('ZeroFriend', 'Yeoman Zqfriend')
        for name in ('maxtransferout', 'transferperlevel', 'transferreceive'):
            with self.subTest(setting=name):
                for reset, normal in SETTINGS.items():
                    self.setting(reset, normal)
                self.setting(name, 0)
                body = self.show(client, 'bank.php?op=transfer', 'Send Gold')
                if name == 'maxtransferout':
                    self.assertIn('Nothing more can be sent today: the least is 8 gold, and you have 0 left.', said(body))
                    self.assertIn('you are not allowed to transfer more than 0 gold total per day', answer(self.search(client, 'Zqfriend', '8'))[1][0])
                    continue
                body = self.search(client, 'Zqfriend', '8')
                self.assertEqual([None], [row['button'] for row in people(body)])
                self.assertEqual('Level 9 Elf · 0 at most' if name == 'transferperlevel' else "Level 9 Elf · can't take more today", people(body)[0]['line'])

    def test_the_interest_line_under_at_and_over_the_limit(self):
        client = self.customer('Interest')
        stops = 'Gold in the bank is safe when you die. The bank pays nothing on as much as you have in it: its limit is 100,000 gold.'
        for bank, words in [(99999, PAYS), (100000, stops), (100001, stops), (-1, 'Your debt grows with interest each new day.')]:
            with self.subTest(bank=bank):
                self.put(client.acctid, goldinbank=bank)
                self.assertEqual(words, block(self.bank(client), 'rz-bankpays'))
        self.setting('fightsforinterest', 10)
        self.put(client.acctid, goldinbank=50)
        self.assertEqual(PAYS.replace('had 4', 'had 10'), block(self.bank(client), 'rz-bankpays'))

    def test_each_press_to_the_number_and_the_next(self):
        client = self.customer('Depositor', gold=1457, goldinbank=3741)
        body = self.press_all(client, self.bank(client))
        self.assertEqual((0, 5198), self.money(client))
        self.assertEqual(['deposited 1457 gold in the bank'], self.logs(client))
        heading, lines_, gains, lost = answer(body)
        self.assertEqual(('1,457 Gold Is in the Bank', [], False), (heading, gains, lost))
        self.assertEqual(['Elessa records your deposit of 1,457 gold in her ledger. "Thank you, Farmboy Depositor. You now have a balance of 5,198 gold in the bank and 0 gold in hand."'], lines_)
        self.assertEqual([('In the bank', '5,198 gold'), ('On you', '0 gold')], tiles(body))
        self.assertIsNone(gold_button(body))
        self.assertNotIn('rz-shop-story', body)
        self.assertEqual(PAYS, block(body, 'rz-bankpays'))
        # A second press from the page after it: a withdrawal, then a deposit of an amount.
        body = self.press_box(client, body, '700', withdraw=True)
        self.assertEqual((700, 4498), self.money(client))
        self.assertEqual('700 Gold Is on You', answer(body)[0])
        self.assertIn('records your withdrawal of 700 gold', answer(body)[1][0])
        self.assertIn('a balance of 4,498 gold in the bank and 700 gold in hand', answer(body)[1][0])
        body = self.press_box(client, body, '200')
        self.assertEqual((500, 4698), self.money(client))
        self.assertEqual('200 Gold Is in the Bank', answer(body)[0])
        # 0 and nothing are all of it, both ways.
        body = self.press_box(client, body, '0')
        self.assertEqual((0, 5198), self.money(client))
        body = self.press_box(client, body, '', withdraw=True)
        self.assertEqual((5198, 0), self.money(client))
        body = self.press_box(client, body, '')
        self.assertEqual((0, 5198), self.money(client))
        body = self.press_box(client, body, '0', withdraw=True)
        self.assertEqual((5198, 0), self.money(client))
        self.assertEqual(['deposited 1457 gold in the bank', 'withdrew 700 gold from the bank', 'deposited 200 gold in the bank', 'deposited 500 gold in the bank',
                          'withdrew 5198 gold from the bank', 'deposited 5198 gold in the bank', 'withdrew 5198 gold from the bank'], self.logs(client))

    def test_too_much_is_an_answer_with_what_was_typed_still_in_the_box(self):
        client = self.customer('Overdraws', gold=100, goldinbank=1200)
        body = self.press_box(client, self.bank(client), '101')
        self.assertEqual((100, 1200), self.money(client))
        heading, lines_, _, lost = answer(body)
        self.assertEqual(('Not Enough on You', True), (heading, lost))
        self.assertIn('ERROR: Not enough gold in hand to deposit.', lines_[0])
        self.assertIn('You plunk your 100 gold on the counter and declare that you would like to deposit all 101 gold of it.', lines_[0])
        self.assertEqual('Elessa says, "You have a balance of 1,200 gold in the bank."', lines_[-1])
        self.assertEqual('101', box(body)[1])
        body = self.press_box(client, body, '1201', withdraw=True)
        self.assertEqual((100, 1200), self.money(client))
        heading, lines_, _, lost = answer(body)
        self.assertEqual(('Not Enough in the Bank', True), (heading, lost))
        self.assertIn('ERROR: Not enough gold in the bank to withdraw.', lines_[0])
        self.assertIn('informed that you have 1,200 gold in your account, you declare that you would like to withdraw all 1,201 of it.', lines_[1])
        self.assertIn('take basic arithmetic', lines_[2])
        self.assertEqual('Elessa scans through her ledger, "You have a balance of 1,200 gold in the bank."', lines_[3])
        self.assertEqual('1201', box(body)[1])
        self.assertEqual([], self.logs(client))
        body = self.press_box(client, body, '1200', withdraw=True)
        self.assertEqual((1300, 0), self.money(client))

    def test_a_debt_paid_off_in_part_and_with_more(self):
        client = self.customer('Debtor', gold=500, goldinbank=-100)
        body = self.press_all(client, self.bank(client))
        self.assertEqual((400, 0), self.money(client))
        self.assertEqual('Your Debt Is Paid Off', answer(body)[0])
        self.assertIn('a balance of 0 gold in the bank and 400 gold in hand', answer(body)[1][0])
        self.assertEqual(['deposited 100 gold in the bank'], self.logs(client))
        self.put(client.acctid, gold=30, goldinbank=-1100)
        body = self.press_all(client, self.bank(client))
        self.assertEqual((0, -1070), self.money(client))
        self.assertEqual('30 Gold Paid on Your Debt', answer(body)[0])
        self.assertIn('You now have a debt of 1,070 gold to the bank and 0 gold in hand.', answer(body)[1][0])
        self.assertEqual([('You owe', '1,070 gold'), ('On you', '0 gold')], tiles(body))
        self.put(client.acctid, gold=80, goldinbank=-100)
        body = self.press_box(client, self.bank(client), '50')
        self.assertEqual((30, -50), self.money(client))
        self.assertEqual('50 Gold Paid on Your Debt', answer(body)[0])
        self.put(client.acctid, gold=90, goldinbank=-50)
        body = self.press_box(client, self.bank(client), '90')
        self.assertEqual((0, 40), self.money(client))
        self.assertEqual('Your Debt Is Paid Off', answer(body)[0])
        # Too much for the purse, in debt: the debt's line ends the answer.
        self.put(client.acctid, gold=10, goldinbank=-60)
        body = self.press_box(client, self.bank(client), '11')
        self.assertEqual('Elessa says, "You have a debt of 60 gold to the bank."', answer(body)[1][-1])
        # A debtor has no Withdraw; a forged one is refused with the withdrawal page's own debt line.
        self.put(client.acctid, gold=10, goldinbank=-60)
        _, fields = self.form(self.bank(client), 'bank.php?op=depositfinish')
        self.allow(client.acctid, 'bank.php?op=withdrawfinish')
        body = self.page(client.request('bank.php?op=withdrawfinish', {**fields, 'amount': '5'}), 200, BANK)
        self.assertEqual('Elessa scans through her ledger, "You have a debt of 60 gold in the bank."', answer(body)[1][-1])
        # 0 is still all of the purse, past the debt.
        self.put(client.acctid, gold=90, goldinbank=-50)
        self.press_box(client, self.bank(client), '0')
        self.assertEqual((0, 40), self.money(client))

    def test_the_loan(self):
        client = self.customer('Borrower', gold=10, goldinbank=0)
        body = self.show(client, 'bank.php?op=borrow', 'Take Out a Loan')
        self.assertEqual(('bank.php', 'The Bank'), way_out(body))
        self.assertEqual('At level 8 the bank lends you up to 160 gold. You owe interest on it every new day.', block(body, 'rz-lead'))
        self.assertNotIn('goes first', body)
        self.assertRegex(body, r'<input id="bank-loan" name="amount" inputmode="numeric" autocomplete="off" required value="">')
        lines_ = block(body, 'rz-shop-lines')
        for words in ['Elessa scans through her ledger, "You have a balance of 0 gold in the bank."',
                      'How much would you like to borrow Farmboy Borrower? At your level, you may borrow up to a total of 160 from the bank.',
                      '(Money will be withdrawn until you have none left, the remainder will be borrowed)']:
            self.assertIn(words, lines_)
        self.assertNotIn('id="rz-nav"', body)
        # Within the limit, without gold in the bank.
        body = self.loan(client, '100')
        self.assertEqual((110, -100), self.money(client))
        self.assertEqual(['borrows 100 gold from the bank'], self.logs(client))
        heading, lines_, _, _ = answer(body)
        self.assertEqual('100 Gold Borrowed', heading)
        self.assertEqual(['You borrow 100 gold.', 'Elessa records your withdrawal of 100 gold in her ledger. "Thank you, Farmboy Borrower. You now have a debt of 100 gold to the bank and 110 gold in hand."'], lines_)
        self.assertEqual(('village.php', 'Degolburg'), way_out(body))
        self.assertNotIn('rz-shop-story', body)
        # Over it: refused on the loan's page, with what was typed still in the box; at it: lent.
        body = self.loan(client, '61', title='Borrow More', answered='Borrow More')
        self.assertEqual((110, -100), self.money(client))
        heading, lines_, _, lost = answer(body)
        self.assertEqual(('Not Lent', True), (heading, lost))
        self.assertIn('you may only borrow up to a total of 160 gold.', lines_[0])
        self.assertRegex(body, r'<input id="bank-loan"[^>]* value="61">')
        self.assertEqual('At level 8 the bank lends you up to 160 gold. You owe 100 of it already. You owe interest on it every new day.', block(body, 'rz-lead'))
        self.assertEqual(('bank.php', 'The Bank'), way_out(body))
        address, fields = self.form(body, 'bank.php?op=withdrawfinish')
        body = self.page(client.request(address, {**fields, 'amount': '60'}), 200, BANK)
        self.assertEqual((170, -160), self.money(client))
        # With gold in the bank, that goes first.
        self.put(client.acctid, gold=0, goldinbank=3741)
        body = self.show(client, 'bank.php?op=borrow', 'Take Out a Loan')
        self.assertIn('What you have in the bank goes first: 3,741 gold. Only the rest is a loan.', said(body))
        body = self.loan(client, '3901')
        self.assertEqual((3901, -160), self.money(client))
        self.assertEqual(['You withdraw your remaining 3,741 gold.', 'Additionally, you borrow 160 gold.'], answer(body)[1][:2])
        self.assertEqual(['withdrew 3901 gold from the bank', 'borrows 160 gold from the bank'], self.logs(client)[-2:])
        self.put(client.acctid, gold=0, goldinbank=500)
        body = self.loan(client, '200')
        self.assertEqual((200, 300), self.money(client))
        self.assertEqual('200 Gold Is on You', answer(body)[0])

    def test_the_old_addresses_show_the_bank(self):
        client = self.customer('OldBank', gold=40, goldinbank=70)
        for address in ['bank.php?op=deposit', 'bank.php?op=withdraw', 'bank.php?op=depositfinish', 'bank.php?op=depositall', 'bank.php?op=withdrawfinish']:
            with self.subTest(address=address):
                body = self.show(client, address, BANK)
                self.assertEqual('Deposit It All 40 gold', gold_button(body))
                self.assertIsNone(answer(body))
                self.assertEqual((40, 70), self.money(client))
        for address in ['bank.php?op=transfer2', 'bank.php?op=transfer3']:
            with self.subTest(address=address):
                body = self.show(client, address, 'Send Gold')
                self.assertIn('class="rz-paperform"', body)
                self.assertEqual((40, 70), self.money(client))

    def test_two_presses_a_reload_another_form_at_the_bank(self):
        client = self.customer('TwiceBank', gold=300, goldinbank=100)
        other = self.customer('OtherBank', gold=300, goldinbank=100)
        body = self.bank(client)
        address, fields = self.form(body, 'bank.php?op=depositall')
        first = self.at_once(client, address, fields)
        self.assertEqual((0, 400), self.money(client))
        self.assertEqual(1, len(self.logs(client)))
        again = client.request(address, fields)
        self.assertEqual((409, answer(first)[0]), (again[0], answer(again[2])[0]))
        self.assertEqual((0, 400), self.money(client))
        # Another player's form (403 for its session's token), and this session's with their one-use token.
        self.put(client.acctid, gold=50)
        mine = self.form(self.bank(client), 'bank.php?op=depositfinish')[1]
        theirs = self.form(self.bank(other), 'bank.php?op=depositfinish')[1]
        self.assertEqual(403, client.request('bank.php?op=depositfinish', {**theirs, 'amount': '1'})[0])
        self.expired(client.request('bank.php?op=depositfinish', {**mine, 'action_token': theirs['action_token'], 'amount': '1'}))
        # The box's token cannot borrow, nor spend the gold button, and the loan's cannot deposit.
        body = self.bank(client)
        mine = self.form(body, 'bank.php?op=depositfinish')[1]
        self.expired(client.request('bank.php?op=withdrawfinish', {**mine, 'amount': '500', 'borrow': 'x'}))
        self.bank(client)
        self.expired(client.request('bank.php?op=depositall', mine))
        lending = self.form(self.show(client, 'bank.php?op=borrow'), 'bank.php?op=withdrawfinish')[1]
        self.allow(client.acctid, 'bank.php?op=depositfinish')
        lending.pop('borrow')
        self.expired(client.request('bank.php?op=depositfinish', {**lending, 'amount': '1'}))
        self.assertEqual((50, 400), self.money(client))
        self.assertEqual(1, len(self.logs(client)))
        # Two presses of the loan lend once.
        address, fields = self.form(self.show(client, 'bank.php?op=borrow'), 'bank.php?op=withdrawfinish')
        self.put(client.acctid, goldinbank=0)
        address, fields = self.form(self.show(client, 'bank.php?op=borrow'), 'bank.php?op=withdrawfinish')
        self.at_once(client, address, {**fields, 'amount': '40'})
        self.assertEqual((90, -40), self.money(client))

    def test_gold_that_arrives_while_the_page_is_open(self):
        friend = self.customer('Arrives', gold=500, goldinbank=0)
        for name, open_page, address, more in [
            ('gold button', 'bank.php', 'bank.php?op=depositall', {}),
            ('box', 'bank.php', 'bank.php?op=depositfinish', {'amount': '10'}),
            ('withdraw', 'bank.php', 'bank.php?op=depositfinish', {'amount': '10', 'to_address': 'bank.php?op=withdrawfinish'}),
            ('loan', 'bank.php?op=borrow', 'bank.php?op=withdrawfinish', {'amount': '10'}),
        ]:
            with self.subTest(form=name):
                client = self.customer('Waits' + name.replace(' ', ''), gold=100, goldinbank=200)
                _, fields = self.form(self.show(client, open_page), address)
                sent = self.search(friend, 'Waits' + name.replace(' ', ''), '10')
                [row] = people(sent)
                self.page(friend.request(row['address'], row['fields']), 200, BANK)
                before = self.money(client)
                self.assertEqual((100, 210), before)
                more = dict(more)
                where = more.pop('to_address', address)
                self.refused(client.request(where, {**fields, **more}), BANK, 'Return to the bank', 'bank.php',
                             'Your account changed. Return to the bank and try again.')
                self.assertEqual(before, self.money(client))
                self.assertEqual([], self.logs(client))
                self.put(friend.acctid, amountouttoday=0)

    # Send Gold -------------------------------------------------------------------------------------------------------

    def test_send_gold_and_its_limits_on_the_form(self):
        client = self.customer('Sends', gold=1457, goldinbank=3741)
        body = self.show(client, 'bank.php?op=transfer', 'Send Gold')
        self.assertEqual(('bank.php', 'The Bank'), way_out(body))
        self.assertEqual([('On you', '1,457 gold'), ('In the bank', '3,741 gold')], tiles(body))
        self.assertIn('<label for="bank-to">To</label>', body)
        self.assertEqual('(partial names are ok, you will be asked to confirm the transaction before it occurs).', block(body, 'rz-help').split(' From ')[0])
        self.assertIn('From 8 to 200 gold today, and no more than 25 for each of their levels.', said(body))
        lines_ = block(body, 'rz-shop-lines')
        self.assertIn("Elessa tells you, \"Just so that you are fully aware of our policies, you may only transfer 25 gold per the recipient's level.", lines_)
        self.assertIn('Similarly, you may transfer no more than 200 gold total during the day."', lines_)
        self.assertNotIn('already transferred', lines_)
        self.assertNotIn('id="rz-nav"', body)
        self.put(client.acctid, amountouttoday=50)
        body = self.show(client, 'bank.php?op=transfer', 'Send Gold')
        self.assertIn('From 8 to 150 gold today', said(body))
        self.assertIn('For your knowledge, you have already transferred 50 gold today.', block(body, 'rz-shop-lines'))
        self.neighbour('Corwin', 'Yeoman Zqorwin', level=9)
        self.put(client.acctid, amountouttoday=0)
        cases = [
            # Too little gold: just over what there is, on you and in the bank.
            (dict(gold=30, goldinbank=20), '51', 'How can you transfer 51 gold when you only possess 50?'),
            # The day's limit: 8 x 25.
            (dict(gold=1457, goldinbank=3741), '201', 'you are not allowed to transfer more than 200 gold total per day'),
            (dict(gold=1457, goldinbank=3741, amountouttoday=190), '11', 'you are not allowed to transfer more than 200 gold total per day'),
            # Less than the level.
            (dict(gold=1457, goldinbank=3741, amountouttoday=0), '7', 'at least as much as your level'),
            (dict(gold=1457, goldinbank=3741), '0', 'at least as much as your level'),
        ]
        for fields, amount, words in cases:
            with self.subTest(amount=amount, fields=fields):
                self.put(client.acctid, **fields)
                body = self.search(client, 'Zqorwin', amount)
                heading, lines_, _, lost = answer(body)
                self.assertEqual(('Gold Not Sent', True), (heading, lost))
                self.assertIn(words, lines_[0])
                self.assertIn('value="Zqorwin"', body)
                self.assertIn(f'id="bank-much" name="amount" inputmode="numeric" autocomplete="off" aria-describedby="bank-limits" value="{amount}"', body)
                self.assertEqual([], people(body))
        # At each limit and just under it the name is looked for.
        for fields, amount in [(dict(gold=30, goldinbank=20, amountouttoday=0), '50'), (dict(gold=1457, goldinbank=3741), '200'),
                               (dict(gold=1457, goldinbank=3741, amountouttoday=190), '10'), (dict(gold=1457, goldinbank=3741, amountouttoday=0), '8'),
                               (dict(gold=1457, goldinbank=3741), '199')]:
            with self.subTest(amount=amount, fields=fields):
                self.put(client.acctid, **fields)
                body = self.search(client, 'Zqorwin', amount)
                self.assertIsNone(answer(body))
                self.assertEqual([f'Send {amount}'], [row['button'] for row in people(body)])
        # In debt: her line, and no form on opening; after a press, what was typed still in the boxes.
        self.put(client.acctid, goldinbank=-5, amountouttoday=0)
        body = self.show(client, 'bank.php?op=transfer', 'Send Gold')
        self.assertIn('refuses to transfer money for someone who is in debt', block(body, 'rz-shop-lines'))
        self.assertNotIn('rz-paperform', body)
        body = self.search(client, 'Zqorwin', '20')
        self.assertIn('in debt', answer(body)[1][0])
        self.assertIn('value="Zqorwin"', body)
        self.assertNotIn('op=transfer3', body)

    def test_who_gets_it(self):
        client = self.customer('Asks', gold=1457, goldinbank=3741)
        corwin = self.neighbour('Corwin', 'Yeoman Zqorwin', level=9)
        self.neighbour('Coswin', 'Farmboy Zqoswin', level=3, race='Troll')
        self.neighbour('Locked', 'Yeoman Zqlocked', locked=1)
        body = self.search(client, 'Zq', '100')
        self.assertEqual(('bank.php', 'The Bank'), way_out(body))
        self.assertEqual('You typed "Zq". Who gets the 100 gold?', block(body, 'rz-lead'))
        found = people(body)
        self.assertEqual(['Yeoman Zqorwin', 'Farmboy Zqoswin'], sorted((row['name'] for row in found), key=lambda name: name.split()[1]))
        by = {row['name']: row for row in found}
        self.assertEqual(('Level 9 Elf', 'Send 100', 'Send 100 gold to Yeoman Zqorwin', {'to': 'Corwin', 'amount': '100'}, None),
                         (by['Yeoman Zqorwin']['line'], by['Yeoman Zqorwin']['button'], by['Yeoman Zqorwin']['label'],
                          {k: by['Yeoman Zqorwin']['fields'][k] for k in ('to', 'amount')}, by['Yeoman Zqorwin']['link']))
        self.assertEqual(('Level 3 Troll · 75 at most', None), (by['Farmboy Zqoswin']['line'], by['Farmboy Zqoswin']['button']))
        self.assertIn("It leaves your hand, then your account. You can't take it back.", said(body))
        # A row's level and race are what the warriors' list shows any player already.
        self.allow(client.acctid, 'list.php?page=1')
        self.assertIn('Level 9 Elf', said(self.page(client.request('list.php?page=1'), 200)))
        # The player is not in the list: a name that finds them and another shows the other.
        mine = self.query('SELECT name FROM accounts WHERE acctid=?', [client.acctid])[0]['name']
        self.put(client.acctid, name='Yeoman Zqasks')
        body = self.search(client, 'Zqas', '100')
        self.assertIn('You may not transfer money to yourself', answer(body)[1][0])
        body = self.search(client, 'Zq', '100')
        self.assertNotIn('Yeoman Zqasks', [row['name'] for row in people(body)])
        self.put(client.acctid, name=mine)
        # Their limits: a level 3 takes 75 and no more; two transfers today leave room for one more, three none.
        coswin = int(self.query("SELECT acctid FROM accounts WHERE login='Coswin'")[0]['acctid'])
        for amount, count, button in [('74', 0, 'Send 74'), ('75', 0, 'Send 75'), ('76', 0, None), ('75', 2, 'Send 75'), ('75', 3, None)]:
            with self.subTest(amount=amount, received=count):
                self.query('UPDATE accounts SET transferredtoday=? WHERE acctid=?', [count, coswin])
                [row] = people(self.search(client, 'Zqosw', amount))
                self.assertEqual(button, row['button'])
        self.query('UPDATE accounts SET transferredtoday=0 WHERE acctid=?', [coswin])
        # One found who cannot take it: the same page with one row, and her own line under it.
        body = self.search(client, 'Zqosw', '100')
        self.assertEqual([None], [row['button'] for row in people(body)])
        self.assertIn('may only receive up to 75 gold per day', block(body, 'rz-shop-lines'))
        self.assertNotIn('<section class="rz-answer', body)
        self.query('UPDATE accounts SET transferredtoday=3 WHERE acctid=?', [corwin])
        body = self.search(client, 'Zqorw', '100')
        self.assertEqual("Level 9 Elf · can't take more today", people(body)[0]['line'])
        self.assertIn('has received too many transfers today', block(body, 'rz-shop-lines'))
        # Nobody, and more than a hundred.
        body = self.search(client, 'Zqnobody', '100')
        self.assertIn('I can find no one matching that name', answer(body)[1][0])
        self.assertIn('value="Zqnobody"', body)
        body = self.search(client, 'Zqlocked', '100')
        self.assertIn('I can find no one matching that name', answer(body)[1][0])
        for number in range(101):
            self.neighbour(f'Many{number:03d}', f'Farmboy Zqmany{number:03d}')
        body = self.search(client, 'Zqmany', '100')
        self.assertIn('narrowing down the field', answer(body)[1][0])
        self.assertEqual([], people(body))
        self.assertIn('value="Zqmany"', body)

    def test_each_transfer_to_the_number_and_the_checks_between_the_row_and_the_press(self):
        client = self.customer('Giver', gold=30, goldinbank=100)
        corwin = self.neighbour('Taker', 'Yeoman Zqtaker', level=9, gold=5, goldinbank=7)
        [row] = people(self.search(client, 'Zqtaker', '50'))
        body = self.page(client.request(row['address'], row['fields']), 200, BANK)
        self.assertEqual((0, 80), self.money(client))
        self.assertEqual({'gold': '5', 'goldinbank': '57', 'transferredtoday': '1', 'amountouttoday': '0'}, self.account_row(corwin))
        self.assertEqual('50', self.row(client)['amountouttoday'])
        self.assertEqual(['transferred 50 gold to'], self.logs(client))
        [(subject, text_)] = self.mails(corwin)
        self.assertEqual([TRANSFER_SUBJECT], self.read(subject))
        self.assertEqual(['`&%s`6 has transferred `^%s`6 gold to your bank account!', 'Farmboy Giver', 50], self.read(text_))
        heading, lines_, _, _ = answer(body)
        self.assertEqual(('50 Gold Sent to Yeoman Zqtaker', ['Elessa smiles, "The transfer has been completed!"']), (heading, lines_))
        self.assertEqual([('In the bank', '80 gold'), ('On you', '0 gold')], tiles(body))
        self.assertEqual(('village.php', 'Degolburg'), way_out(body))
        # A second send from the page after it.
        self.assertIn('bank.php?op=transfer', [href for _, href, _ in links(body)])
        [row] = people(self.search(client, 'Zqtaker', '40'))
        self.page(client.request(row['address'], row['fields']), 200, BANK)
        self.assertEqual((0, 40), self.money(client))
        # What changes between the row and the press, checked on the locked accounts, is an answer on Send Gold.
        self.put(client.acctid, gold=1000, goldinbank=0, amountouttoday=0)
        self.query('UPDATE accounts SET transferredtoday=0 WHERE acctid=?', [corwin])
        for name, change, undo, words in [
            ('the day', lambda: self.setting('maxtransferout', 10), lambda: self.setting('maxtransferout', 25), 'not allowed to transfer more than 80 gold'),
            ('their level', lambda: self.setting('transferperlevel', 10), lambda: self.setting('transferperlevel', 25), 'may only receive up to 90 gold'),
            ('their count', lambda: self.query('UPDATE accounts SET transferredtoday=3 WHERE acctid=?', [corwin]),
             lambda: self.query('UPDATE accounts SET transferredtoday=0 WHERE acctid=?', [corwin]), 'has received too many transfers today'),
            ('locked', lambda: self.query('UPDATE accounts SET locked=1 WHERE acctid=?', [corwin]),
             lambda: self.query('UPDATE accounts SET locked=0 WHERE acctid=?', [corwin]), 'run into an accounting error'),
        ]:
            with self.subTest(name):
                [row] = people(self.search(client, 'Zqtaker', '100'))
                change()
                before = (self.money(client), self.account_row(corwin), len(self.mails(corwin)))
                body = self.page(client.request(row['address'], row['fields']), 200, 'Send Gold')
                heading, lines_, _, lost = answer(body)
                self.assertEqual(('Gold Not Sent', True), (heading, lost))
                self.assertIn(words, lines_[0])
                self.assertIn('value="Taker"', body)
                self.assertEqual(before, (self.money(client), self.account_row(corwin), len(self.mails(corwin))))
                undo()
        # The player's own purse changed since the row: the bank says so.
        [row] = people(self.search(client, 'Zqtaker', '100'))
        self.put(client.acctid, gold=999)
        self.refused(client.request(row['address'], row['fields']), BANK, 'Return to the bank', 'bank.php',
                     'Your account changed. Return to the bank and try again.')
        self.assertEqual((999, 0), self.money(client))
        # Off since: the transfer pages are refused as before.
        [row] = people(self.search(client, 'Zqtaker', '100'))
        self.setting('allowgoldtransfer', 0)
        self.assertEqual(403, client.request(row['address'], row['fields'])[0])
        self.assertEqual((999, 0), self.money(client))

    def test_more_than_an_account_holds_is_refused(self):
        """A deposit, "Deposit It All" and gold sent that would pass 2,147,483,647: 409 in the bank's frame, nothing written on either side, no letter, no line in either log. What still fits goes in
        (maintenance task 91; until then the database refused it, a 500 with a line in the error log)."""
        full, says = 2147483647, 'An account at the bank holds 2,147,483,647 gold at most. Nothing was changed.'
        client = self.customer('Brimful', gold=500, goldinbank=full - 100)
        taker = self.neighbour('BrimTaker', 'Yeoman Zqbrim', level=9, gold=5, goldinbank=full - 40)
        errors = self.error_log.read_text(errors='replace')
        both = lambda: (self.money(client), self.account_row(client.acctid), self.account_row(taker), self.mails(taker), self.logs(client))  # noqa: E731
        before = both()
        for name, press in (('a deposit', lambda: ('bank.php?op=depositfinish', {**self.form(self.bank(client), 'bank.php?op=depositfinish')[1], 'amount': '101'})),
                            ('nothing typed', lambda: ('bank.php?op=depositfinish', {**self.form(self.bank(client), 'bank.php?op=depositfinish')[1], 'amount': ''})),
                            ('all of it', lambda: self.form(self.bank(client), 'bank.php?op=depositall')),
                            ('gold sent', lambda: next((row['address'], row['fields']) for row in people(self.search(client, 'Zqbrim', '41'))))):
            with self.subTest(name):
                self.refused(client.request(*press()), BANK, 'Return to the bank', 'bank.php', says)
                self.assertEqual(before, both())
        self.assertEqual(errors, self.error_log.read_text(errors='replace'))
        # To the last piece of gold.
        [row] = people(self.search(client, 'Zqbrim', '40'))
        self.page(client.request(row['address'], row['fields']), 200, BANK)
        self.assertEqual((str(full), 1), (self.account_row(taker)['goldinbank'], len(self.mails(taker))))
        self.press_box(client, self.bank(client), '100')
        self.assertEqual((360, full), self.money(client))

    def test_more_than_a_player_can_carry_is_refused(self):
        """A withdrawal, all of it and a loan that would take the purse past 2,147,483,647: 409 in the bank's frame with the reason, nothing written, no line in either log. What just fits is paid out
        (maintenance task 91; until then "Your account changed.", which isn't why)."""
        full, says = 2147483647, 'You can carry 2,147,483,647 gold at most. Nothing was changed.'
        client = self.customer('Bulging', gold=full - 100, goldinbank=101)
        errors = self.error_log.read_text(errors='replace')

        def pays_out(amount, borrow=False):
            if borrow:
                address, fields = self.form(self.show(client, 'bank.php?op=borrow', 'Take Out a Loan'), 'bank.php?op=withdrawfinish')
            else:
                address, fields = 'bank.php?op=withdrawfinish', self.form(self.bank(client), 'bank.php?op=depositfinish')[1]
            return address, {**fields, 'amount': amount}

        def refused(name, *press):
            with self.subTest(name):
                before = (self.account_row(client.acctid), self.logs(client))
                self.refused(client.request(*pays_out(*press)), BANK, 'Return to the bank', 'bank.php', says)
                self.assertEqual(before, (self.account_row(client.acctid), self.logs(client)))

        refused('a withdrawal', '101')
        refused('nothing typed', '')
        refused('a loan, after what the bank has', '102', True)
        self.press_box(client, self.bank(client), '100', withdraw=True)
        self.assertEqual((full, 1), self.money(client))
        self.assertEqual(['withdrew 100 gold from the bank'], self.logs(client))
        self.put(client.acctid, gold=full - 100, goldinbank=0)
        refused('a loan', '101', True)
        self.loan(client, '100')
        self.assertEqual((full, -100), self.money(client))
        self.assertEqual(['withdrew 100 gold from the bank', 'borrows 100 gold from the bank'], self.logs(client))
        self.assertEqual(errors, self.error_log.read_text(errors='replace'))

    def test_two_presses_a_reload_another_form_on_send_gold(self):
        client = self.customer('TwiceSends', gold=500, goldinbank=0)
        other = self.customer('OtherSends', gold=500, goldinbank=0)
        first = self.neighbour('TwiceOne', 'Yeoman Zqone')
        second = self.neighbour('TwiceTwo', 'Yeoman Zqtwo')
        found = {row['name']: row for row in people(self.search(client, 'Zq', '20'))}
        body = self.at_once(client, found['Yeoman Zqone']['address'], found['Yeoman Zqone']['fields'])
        self.assertEqual((480, 0), self.money(client))
        self.assertEqual(1, len(self.mails(first)))
        again = client.request(found['Yeoman Zqone']['address'], found['Yeoman Zqone']['fields'])
        self.assertEqual((409, answer(body)[0]), (again[0], answer(again[2])[0]))
        # The other row's form of that page was spent with it.
        status, _, _ = client.request(found['Yeoman Zqtwo']['address'], found['Yeoman Zqtwo']['fields'])
        self.assertEqual(409, status)
        self.assertEqual(0, len(self.mails(second)))
        [mine] = people(self.search(client, 'Zqtwo', '20'))
        [theirs] = people(self.search(other, 'Zqtwo', '20'))
        self.assertEqual(403, client.request(mine['address'], theirs['fields'])[0])
        self.expired(client.request(mine['address'], {**mine['fields'], 'action_token': theirs['fields']['action_token']}))
        # A token for one amount sends no other.
        [mine] = people(self.search(client, 'Zqtwo', '20'))
        self.expired(client.request(mine['address'], {**mine['fields'], 'amount': '40'}))
        self.assertEqual((480, 0), self.money(client))
        self.assertEqual(0, len(self.mails(second)))

    # Dag -------------------------------------------------------------------------------------------------------------

    def test_who_is_wanted(self):
        client = self.customer('Hunter', gold=1457)
        body = self.table(client)
        self.assertEqual(('inn.php', 'The Inn'), way_out(body))
        self.assertIn('Nobody is wanted.', said(body))
        self.assertNotIn('By Bounty', body)
        self.assertEqual('"Ye don\'t have no bounty on ya. I suggest ye be keepin\' it that way."', block(body, 'rz-lead'))
        corwin = self.neighbour('Wanted', 'Yeoman Zqorwin', level=9)
        maren = self.neighbour('Maren', 'Page Zqmaren', level=12, loggedin=1, laston=ahead())
        dead = self.neighbour('Dead', 'Farmboy Zqdead', level=5, alive=0)
        later = self.neighbour('Later', 'Farmboy Zqlater', level=14)
        gone = self.neighbour('Gone', 'Farmboy Zqgone')
        self.bounty(corwin, 600)
        body = self.table(client)
        self.assertEqual(['Yeoman Zqorwin'], [row['name'] for row in people(body)])
        self.assertNotIn('By Bounty', body)
        self.bounty(corwin, 750)
        self.bounty(maren, 600)
        self.bounty(dead, 100)
        self.bounty(later, 5000, when='2999-01-01 00:00:00')
        self.bounty(gone, 900)
        self.bounty(gone, 50, status=1)
        self.bounty(client.acctid, 250)
        self.query('DELETE FROM accounts_output WHERE acctid=?', [gone])
        self.query('DELETE FROM accounts WHERE acctid=?', [gone])
        body = self.table(client)
        found = people(body)
        self.assertEqual(['Yeoman Zqorwin', 'Page Zqmaren', 'Farmboy Hunter', 'Farmboy Zqdead'], [row['name'] for row in found])
        self.assertEqual(['1,350 gold', '600 gold', '250 gold', '100 gold'], [row['chip'] for row in found])
        self.assertTrue(found[0]['line'].startswith('Level 9 · Degolburg · last on: '), found[0]['line'])
        self.assertEqual('Level 12 · online now', found[1]['line'])
        self.assertTrue(found[2]['you'])
        self.assertIn('in the Shades', found[3]['line'])
        self.assertIn('rz-who-dead', found[3]['classes'])
        # A name leads to that player's page, whose way back is Dag (maintenance task 60; until then the inn).
        self.assertEqual(f'bio.php?char={corwin}&ret=runmodule.php%3Fmodule%3Ddag', re.sub(r'&c=[0-9-]+', '', found[0]['link']))
        self.assertIn('"Well, it be lookin like ye have 250 gold on yer head currently.', block(body, 'rz-lead'))
        self.assertNotIn('5,000', body)
        self.assertRegex(body, r'<a href="runmodule\.php\?module=dag&amp;op=list&amp;sort=bounty" aria-current="true">By Bounty</a>')
        body = self.show(client, 'runmodule.php?module=dag&op=list&sort=level', DAG)
        self.assertEqual(['Page Zqmaren', 'Yeoman Zqorwin', 'Farmboy Hunter', 'Farmboy Zqdead'], [row['name'] for row in people(body)])
        # The old pages' addresses show this one.
        for address in ['runmodule.php?module=dag&op=list', 'runmodule.php?module=dag&op=addbounty']:
            with self.subTest(address=address):
                body = self.table(client, address)
                self.assertIn('Set a Bounty', said(body))
                self.assertEqual(4, len(people(body)))
        # A name leads to that player's page.
        link = people(self.table(client))[0]['link']
        bio = self.page(client.request(link), 200, 'Yeoman Zqorwin')
        # Its way back is Dag, not the inn (maintenance task 60).
        self.assertRegex(bio, r'href="runmodule\.php\?module=dag&(?:amp;)?c=[0-9-]+"')
        self.assertNotRegex(bio, r'href="inn\.php')

    def test_the_form_and_his_talk(self):
        client = self.customer('Reader', gold=1457)
        body = self.table(client)
        self.assertIn('50 to 200 gold for each of their levels, level 3 or higher. Dag takes 10% on top. You can set 5 more today.', said(body))
        self.assertIn('<label for="dag-contractname">Who</label>', body)
        self.assertIn('<label for="dag-amount">How much gold</label>', body)
        story = block(body, 'rz-shop-story')
        places = [story.index(words) for words in ["You stroll over to Dag Durnick", "Ye probably be wantin' to know if there's a price on yer head", 'Dag fishes a small leather bound book',
                                                    "Deese ain't the most recent figgers", 'Dag Durnick glances up at you', 'they got to be at least level 3', 'there be a 10% listin\' fee']]
        self.assertEqual(sorted(places), places)
        self.assertNotIn("class='col", body[body.index('class="rz-shop-story"'):body.index('</main>')])
        self.assertNotIn('id="rz-nav"', body)
        self.query("UPDATE module_settings SET value='0' WHERE modulename='dag' AND setting='bountyfee'")
        self.assertNotIn('on top', said(self.table(client)))
        self.quota_spent(client)
        body = self.table(client)
        self.assertNotIn('op=finalize', body)
        self.assertIn('Ye already be placin\' more than \'nuff bounties', block(body, 'rz-shop-lines'))
        self.assertNotIn('Dag Durnick glances up', said(body))
        # A module's link at his table is in the menu.
        self.setting('fixture_bank_does', 'leads')
        body = self.table(client)
        self.assertIn('id="rz-nav"', body)
        self.assertIn("The Fixture's Corner", said(body) + body)

    def test_each_bounty_to_the_number_and_each_refusal(self):
        client = self.customer('Setter', gold=5000)
        corwin = self.neighbour('Corwin', 'Yeoman Zqorwin', level=9)
        young = self.neighbour('Young', 'Farmboy Zqyoung', level=2)
        for who in ['Yeoman Zqorwin', 'corwin', 'YEOMAN ZQORWIN']:
            with self.subTest(who=who):
                before = self.money(client)[0]
                body = self.set_bounty(client, who, '500')
                self.assertEqual(before - 550, self.money(client)[0])
                heading, lines_, gains, lost = answer(body)
                self.assertEqual(('A Bounty on Yeoman Zqorwin', [('gold', '550', 'gold paid')], False), (heading, gains, lost))
                self.assertEqual('You slide the coins towards Dag Durnick, who deftly palms them from the table.', lines_[0])
                self.assertIn("I'll just be takin' me 10% listin' fee offa the top. The word be put out that ye be wantin' Yeoman Zqorwin taken care of.", lines_[1])
                self.assertNotIn('rz-shop-story', body)
                self.assertNotIn('Zqorwin', ' '.join(row['name'] for row in people(body)), 'a bounty shows before its time')
        self.assertEqual([(500, client.acctid, 0)] * 3, self.bounties(corwin))
        self.assertEqual(['spent 550 to place a 500 bounty on Yeoman Zqorwin'] * 3, self.logs(client))
        self.assertEqual('3', self.query("SELECT value FROM module_userprefs WHERE modulename='dag' AND setting='bounties' AND userid=?", [client.acctid])[0]['value'])
        self.assertIn('You can set 2 more today.', said(self.table(client)))
        # Each refusal: an answer at the top, with what was typed still in the boxes, and nothing changed.
        cases = [('Zqnobody', '500', "There not be anyone I be knowin' of by that name."),
                 ('Setter', '500', 'contract on yerself'),
                 ('Young', '500', 'I told ye that I not be an assassin.'),
                 ('Corwin', '449', "That mark be needin' at least 450 gold to be worth me time."),
                 ('Corwin', '450', "A bounty o' 1,500 already be on their head"),
                 ('Corwin', '4000', "That's way more'n Yeoman Zqorwin be worth")]
        self.put(client.acctid, gold=20000)
        for who, amount, words in cases:
            with self.subTest(who=who, amount=amount):
                gold = self.money(client)[0]
                body = self.set_bounty(client, who, amount)
                heading, lines_, gains, lost = answer(body)
                self.assertEqual(('No Bounty Set', [], True), (heading, gains, lost))
                self.assertIn(words, ' '.join(lines_))
                self.assertIn(f'name="contractname" autocomplete="off" value="{who}"', body)
                self.assertIn(f'name="amount" inputmode="numeric" autocomplete="off" value="{amount}"', body)
                self.assertEqual(gold, self.money(client)[0])
        self.assertEqual(3, len(self.bounties(corwin)))
        self.assertEqual([], self.bounties(young))
        self.query('DELETE FROM bounty WHERE target=?', [corwin])
        body = self.set_bounty(client, 'Corwin', '1801')
        self.assertIn('set one of 1,800', ' '.join(answer(body)[1]))
        self.put(client.acctid, gold=549)
        body = self.set_bounty(client, 'Corwin', '500')
        self.assertIn("Ye don't be havin enough gold", answer(body)[1][0])
        self.put(client.acctid, gold=550)
        self.assertEqual('A Bounty on Yeoman Zqorwin', answer(self.set_bounty(client, 'Corwin', '500'))[0])
        self.assertEqual(0, self.money(client)[0])
        # The fifth of the day, then none left: his line, and no second copy of it where the form stood.
        self.put(client.acctid, gold=5000)
        self.set_bounty(client, 'Corwin', '450')
        body = self.table(client)
        self.assertNotIn('op=finalize', body)
        self.assertEqual(5000 - 495, self.money(client)[0])

    def test_the_day_fills_between_the_page_and_the_press(self):
        client = self.customer('Filled', gold=5000)
        self.neighbour('Corwin', 'Yeoman Zqorwin', level=9)
        body = self.table(client)
        _, fields = self.form(body, 'runmodule.php?module=dag&op=finalize')
        self.quota_spent(client)
        status, _, body = client.request('runmodule.php?module=dag&op=finalize', {**fields, 'contractname': 'Corwin', 'amount': '500'})
        self.assertEqual(409, status, said(body)[:600])
        self.assertIn('Your account changed. Return to Dag Durnick and try again.', said(body))
        self.assertEqual(5000, self.money(client)[0])

    def test_part_of_a_name_shows_who_it_is_first(self):
        client = self.customer('Seeker', gold=5000)
        corwin = self.neighbour('Corwin', 'Yeoman Zqorwin', level=9)
        coswin = self.neighbour('Coswin', 'Farmboy Zqoswin', level=3, race='Troll')
        for typed, names in [('Zqorw', ['Yeoman Zqorwin']), ('Zqo', ['Yeoman Zqorwin', 'Farmboy Zqoswin'])]:
            with self.subTest(typed=typed):
                body = self.set_bounty(client, typed, '500')
                self.assertEqual(5000, self.money(client)[0])
                self.assertEqual([], self.bounties(corwin) + self.bounties(coswin))
                self.assertIn("There be a couple of 'em that ye could be talkin' about. Which one ye be meaning?", block(body, 'rz-lead'))
                found = {row['name']: row for row in people(body)}
                self.assertEqual(sorted(names), sorted(found))
                row = found['Yeoman Zqorwin']
                self.assertEqual(('Set 500 550 gold', 'Set 500 gold on Yeoman Zqorwin, 550 gold in all', {'contractname': 'Yeoman Zqorwin', 'amount': '500'}),
                                 (row['button'], row['label'], {k: row['fields'][k] for k in ('contractname', 'amount')}))
                self.assertEqual(('runmodule.php?module=dag', 'Dag'), way_out(body))
        # A row's button sets it, at what it said.
        found = {row['name']: row for row in people(self.set_bounty(client, 'Zqo', '500'))}
        body = self.page(client.request(found['Yeoman Zqorwin']['address'], found['Yeoman Zqorwin']['fields']), 200, DAG)
        self.assertEqual(('A Bounty on Yeoman Zqorwin', [('gold', '550', 'gold paid')]), (answer(body)[0], answer(body)[2]))
        self.assertEqual([(500, client.acctid, 0)], self.bounties(corwin))
        self.assertEqual(4450, self.money(client)[0])
        for number in range(101):
            self.neighbour(f'Many{number:03d}', f'Farmboy Zqmany{number:03d}')
        body = self.set_bounty(client, 'Zqmany', '500')
        self.assertIn('Ye be describing near half th\' town', answer(body)[1][0])
        self.assertEqual(4450, self.money(client)[0])

    def test_a_level_a_fee_and_the_gold_changed_since_the_page(self):
        client = self.customer('Changes', gold=5000)
        corwin = self.neighbour('Corwin', 'Yeoman Zqorwin', level=9)
        fee = lambda value: self.query("UPDATE module_settings SET value=? WHERE modulename='dag' AND setting='bountyfee'", [value])  # noqa: E731
        # The fee: the form's and the row's buttons said 550 gold, so neither pays another price.
        _, fields = self.form(self.table(client), 'runmodule.php?module=dag&op=finalize')
        fee('20')
        self.expired(client.request('runmodule.php?module=dag&op=finalize', {**fields, 'contractname': 'Corwin', 'amount': '500'}))
        fee('10')
        [row] = people(self.set_bounty(client, 'Zqorw', '500'))
        fee('20')
        self.expired(client.request(row['address'], row['fields']))
        fee('10')
        self.assertEqual((5000, []), (self.money(client)[0], self.bounties(corwin)))
        # The level: the check is on the locked account, in his words.
        [row] = people(self.set_bounty(client, 'Zqorw', '450'))
        self.query('UPDATE accounts SET level=10 WHERE acctid=?', [corwin])
        body = self.page(client.request(row['address'], row['fields']), 200, DAG)
        self.assertIn('at least 500 gold', answer(body)[1][0])
        self.assertEqual((5000, []), (self.money(client)[0], self.bounties(corwin)))
        self.query('UPDATE accounts SET level=9 WHERE acctid=?', [corwin])
        # The day's limit lowered to nothing: his line, and nothing is set.
        [row] = people(self.set_bounty(client, 'Zqorw', '500'))
        limit = lambda value: self.query("UPDATE module_settings SET value=? WHERE modulename='dag' AND setting='maxbounties'", [value])  # noqa: E731
        limit('0')
        body = self.page(client.request(row['address'], row['fields']), 200, DAG)
        self.assertEqual('No Bounty Set', answer(body)[0])
        self.assertIn("placin' more than 'nuff bounties", ' '.join(answer(body)[1]))
        self.assertEqual((5000, []), (self.money(client)[0], self.bounties(corwin)))
        limit('5')
        # The gold: the account changed, and Dag says so.
        _, fields = self.form(self.table(client), 'runmodule.php?module=dag&op=finalize')
        self.put(client.acctid, gold=6000)
        self.refused(client.request('runmodule.php?module=dag&op=finalize', {**fields, 'contractname': 'Corwin', 'amount': '500'}), DAG,
                     'Talk to Dag Durnick', 'runmodule.php?module=dag', 'Your account changed. Return to Dag Durnick and try again.')
        [row] = people(self.set_bounty(client, 'Zqorw', '500'))
        self.put(client.acctid, gold=7000)
        self.refused(client.request(row['address'], row['fields']), DAG, 'Talk to Dag Durnick', 'runmodule.php?module=dag',
                     'Your account changed. Return to Dag Durnick and try again.')
        self.assertEqual((7000, []), (self.money(client)[0], self.bounties(corwin)))

    def allowed(self, client):
        """The addresses the last page allowed, without the nav's counter."""
        return sorted({re.sub(r'[?&]c=[0-9-]+\Z', '', address) for address in self.read(self.row(client)['allowednavs']) if address})

    def test_the_addresses_each_page_allows(self):
        client = self.customer('Walker', gold=1000, goldinbank=200)
        # Each page allows the player's own page too, by their portrait and name, back to where its way out leads (maintenance task 94).
        own = lambda back: f'bio.php?char={client.acctid}&ret={back}'
        dags = own('runmodule.php%3Fmodule%3Ddag')
        self.bank(client)
        self.assertEqual(['bank.php?op=borrow', 'bank.php?op=depositall', 'bank.php?op=depositfinish', 'bank.php?op=transfer', 'bank.php?op=withdrawfinish', own('village.php'), 'village.php'], self.allowed(client))
        self.put(client.acctid, gold=0, goldinbank=-10)
        self.bank(client)
        self.assertEqual(['bank.php?op=borrow', 'bank.php?op=depositfinish', 'bank.php?op=transfer', own('village.php'), 'village.php'], self.allowed(client))
        self.put(client.acctid, gold=1000, goldinbank=200)
        self.show(client, 'bank.php?op=transfer')
        self.assertEqual(['bank.php', 'bank.php?op=transfer2', own('bank.php')], self.allowed(client))
        self.show(client, 'bank.php?op=borrow')
        self.assertEqual(['bank.php', 'bank.php?op=withdrawfinish', own('bank.php')], self.allowed(client))
        corwin = self.neighbour('Corwin', 'Yeoman Zqorwin')
        self.neighbour('Coswin', 'Farmboy Zqoswin')
        self.search(client, 'Zqo', '20')
        self.assertEqual(['bank.php', 'bank.php?op=transfer3', own('bank.php')], self.allowed(client))
        self.table(client)
        self.assertEqual([own('inn.php'), 'inn.php', 'runmodule.php?module=dag&op=finalize'], self.allowed(client))
        self.bounty(corwin, 500)
        self.bounty(client.acctid, 100)
        self.table(client)
        self.assertEqual(sorted(['inn.php', 'runmodule.php?module=dag&op=finalize', 'runmodule.php?module=dag&op=list&sort=bounty', 'runmodule.php?module=dag&op=list&sort=level',
                                 f'bio.php?char={corwin}&ret=runmodule.php%3Fmodule%3Ddag', f'bio.php?char={client.acctid}&ret=runmodule.php%3Fmodule%3Ddag', own('inn.php')]), self.allowed(client))
        # A page that answers a press also keeps that press's own address, for the same form sent again.
        self.set_bounty(client, 'Zqo', '450')
        self.assertEqual([dags, 'runmodule.php?module=dag', 'runmodule.php?module=dag&op=finalize', 'runmodule.php?module=dag&op=finalize&subfinal=1'], self.allowed(client))
        # The one asking, among several: their row says so and has no button.
        self.put(client.acctid, name='Yeoman Zqowalker')
        found = {row['name']: row for row in people(self.set_bounty(client, 'Zqo', '450'))}
        self.assertEqual((True, None), (found['Yeoman Zqowalker']['you'], found['Yeoman Zqowalker']['button']))
        self.assertEqual(3, len(found))

    def test_two_presses_a_reload_another_form_at_dags(self):
        client = self.customer('TwiceDag', gold=5000)
        other = self.customer('OtherDag', gold=5000)
        corwin = self.neighbour('Corwin', 'Yeoman Zqorwin', level=9)
        coswin = self.neighbour('Coswin', 'Farmboy Zqoswin', level=9)
        _, fields = self.form(self.table(client), 'runmodule.php?module=dag&op=finalize')
        more = {**fields, 'contractname': 'Corwin', 'amount': '500'}
        body = self.at_once(client, 'runmodule.php?module=dag&op=finalize', more)
        self.assertEqual(4450, self.money(client)[0])
        self.assertEqual(1, len(self.bounties(corwin)))
        again = client.request('runmodule.php?module=dag&op=finalize', more)
        self.assertEqual((409, answer(body)[0]), (again[0], answer(again[2])[0]))
        mine = self.form(self.table(client), 'runmodule.php?module=dag&op=finalize')[1]
        theirs = self.form(self.table(other), 'runmodule.php?module=dag&op=finalize')[1]
        self.assertEqual(403, client.request('runmodule.php?module=dag&op=finalize', {**theirs, 'contractname': 'Corwin', 'amount': '500'})[0])
        self.expired(client.request('runmodule.php?module=dag&op=finalize', {**mine, 'action_token': theirs['action_token'], 'contractname': 'Corwin', 'amount': '500'}))
        found = {row['name']: row for row in people(self.set_bounty(client, 'Zqo', '450'))}
        one, two = found['Yeoman Zqorwin'], found['Farmboy Zqoswin']
        self.expired(client.request(one['address'], {**one['fields'], 'contractname': 'Farmboy Zqoswin'}))
        self.assertEqual((4450, 1, 0), (self.money(client)[0], len(self.bounties(corwin)), len(self.bounties(coswin))))
        found = {row['name']: row for row in people(self.set_bounty(client, 'Zqo', '450'))}
        two = found['Farmboy Zqoswin']
        self.at_once(client, two['address'], two['fields'])
        self.assertEqual((3955, 1, 1), (self.money(client)[0], len(self.bounties(corwin)), len(self.bounties(coswin))))

    # Names, lines, templates ----------------------------------------------------------------------------------------

    def test_names_with_html_colors_quotes_and_fifty_characters(self):
        client = self.customer('Painter', gold=5000, goldinbank=0)
        name = "`$Zq<b>x</b> O'Reilly \"Q\" \\ " + 'a' * 30
        shown = "Zq<b>x</b> O'Reilly \"Q\" \\ " + 'a' * 30
        self.assertGreaterEqual(len(shown), 50)
        odd = self.neighbour('Odd', name, level=9)
        body = self.search(client, shown, '50')
        self.assertNotIn('<b>x</b>', body)
        [row] = people(body)
        self.assertEqual(shown, row['name'])
        self.assertEqual('Send 50 gold to ' + shown, row['label'])
        body = self.page(client.request(row['address'], row['fields']), 200, BANK)
        self.assertNotIn('<b>x</b>', body)
        self.assertEqual('50 Gold Sent to ' + shown, answer(body)[0])
        body = self.set_bounty(client, shown, '500')
        self.assertEqual('A Bounty on ' + shown, answer(body)[0])
        self.assertNotIn('<b>x</b>', body)
        self.bounty(odd, 500)
        body = self.table(client)
        self.assertEqual([shown], [each['name'] for each in people(body)])
        self.assertNotIn('<b>x</b>', body)
        body = self.set_bounty(client, 'x</b> "' + 'z', '500')
        self.assertIn('value="x&lt;/b&gt; &quot;z"', body)

    def historical(self, page):
        """1.1.2's own words on its pages, each string output() or translate_inline() was given, codes gone."""
        source = subprocess.run(['git', 'show', f'{HISTORICAL}:{page}'], cwd=ROOT, capture_output=True, text=True, check=True).stdout
        code = (PHP_STRICT + "$found=[]; $t=token_get_all(stream_get_contents(STDIN)); $n=count($t);"
                " for($i=0;$i<$n;$i++){ if(!is_array($t[$i])||$t[$i][0]!==T_STRING||!in_array($t[$i][1],['output','output_notl','translate_inline'],true)) continue;"
                " $j=$i+1; while(is_array($t[$j])&&$t[$j][0]===T_WHITESPACE)$j++; if($t[$j]!=='(') continue; $depth=1; $j++;"
                # Every string literal the call was given, a choice between two among them.
                " $square=0; for(;$j<$n&&$depth>0;$j++){ if($t[$j]==='(')$depth++; elseif($t[$j]===')')$depth--; elseif($t[$j]==='[')$square++; elseif($t[$j]===']')$square--;"
                " elseif($depth===1&&$square===0&&is_array($t[$j])&&$t[$j][0]===T_CONSTANT_ENCAPSED_STRING){ $s=eval('return '.$t[$j][1].';');"
                " $s=str_replace('`%',\"\\x02\",$s); $s=preg_replace('/%%/',\"\\x02\",$s); $s=preg_replace('/%[sd]/',\"\\x01\",$s);"
                " $s=trim(preg_replace('/`./s','',str_replace('`n',' ',$s))); $s=str_replace(\"\\x02\",'%',$s); if(preg_match('/[A-Za-z]/',$s))$found[$s]=true; } } }"
                " echo json_encode(array_keys($found));")
        return json.loads(php_output(subprocess.run([self.php, '-r', code], cwd=ROOT, input=source, capture_output=True, text=True), 'The 1.1.2 lines'))

    def reads(self, line, words):
        parts = [re.escape(' '.join(part.split())) for part in line.split('\x01')]
        return re.search(r'.*?'.join(parts), words) is not None

    def words(self, body):
        return ' '.join(plain(body[body.index('<h1'):body.index('</main>')]).split())

    def test_every_line_of_112_is_read_somewhere(self):
        pages = []
        read = lambda body: pages.append(self.words(body))  # noqa: E731
        client = self.customer('ReadsBank', gold=1000, goldinbank=500, amountouttoday=10)
        read(self.bank(client))
        read(self.press_box(client, self.bank(client), '2000'))
        read(self.press_box(client, self.bank(client), '2000', withdraw=True))
        read(self.press_all(client, self.bank(client)))
        read(self.press_box(client, self.bank(client), '5', withdraw=True))
        read(self.loan(client, '1595'))
        self.put(client.acctid, gold=0, goldinbank=30)
        read(self.loan(client, '100'))
        self.put(client.acctid, gold=0, goldinbank=0)
        read(self.loan(client, '100'))
        read(self.loan(client, '1000', title='Borrow More', answered='Borrow More'))
        read(self.bank(client))
        self.put(client.acctid, gold=10)
        read(self.press_box(client, self.bank(client), '20'))
        _, fields = self.form(self.bank(client), 'bank.php?op=depositfinish')
        self.allow(client.acctid, 'bank.php?op=withdrawfinish')
        read(self.page(client.request('bank.php?op=withdrawfinish', {**fields, 'amount': '5'}), 200, BANK))
        read(self.press_box(client, self.bank(client), '5'))
        read(self.show(client, 'bank.php?op=transfer'))
        self.put(client.acctid, goldinbank=300, gold=1000, amountouttoday=10)
        read(self.show(client, 'bank.php?op=transfer'))
        friend = self.neighbour('ReadsFriend', 'Yeoman Zqfriend', level=9)
        [row] = people(self.search(client, 'Zqfriend', '20'))
        read(self.page(client.request(row['address'], row['fields']), 200, BANK))
        for fields, to, amount in [({}, 'Zqnobody', '20'), ({}, 'ReadsBank', '20'), (dict(gold=5, goldinbank=0), 'Zqfriend', '20'),
                                   (dict(gold=1000), 'Zqfriend', '1000'), ({}, 'Zqfriend', '2')]:
            self.put(client.acctid, amountouttoday=0, **fields)
            read(self.search(client, to, amount))
        self.query('UPDATE accounts SET transferredtoday=3 WHERE acctid=?', [friend])
        read(self.search(client, 'Zqfriend', '20'))
        self.query('UPDATE accounts SET transferredtoday=0, level=1 WHERE acctid=?', [friend])
        read(self.search(client, 'Zqfriend', '100'))
        self.query('UPDATE accounts SET level=9 WHERE acctid=?', [friend])
        [row] = people(self.search(client, 'Zqfriend', '20'))
        self.query('UPDATE accounts SET locked=1 WHERE acctid=?', [friend])
        read(self.page(client.request(row['address'], row['fields']), 200, 'Send Gold'))
        self.query('UPDATE accounts SET locked=0 WHERE acctid=?', [friend])
        for number in range(101):
            self.neighbour(f'Many{number:03d}', f'Farmboy Zqmany{number:03d}')
        read(self.search(client, 'Zqmany', '20'))

        dag = []
        hunter = self.customer('ReadsDag', gold=20000)
        mark = self.neighbour('Mark', 'Yeoman Zqmark', level=9)
        self.neighbour('Marl', 'Yeoman Zqmarl', level=9)
        self.neighbour('Young', 'Farmboy Zqyoung', level=2)
        keep = lambda body: dag.append(self.words(body))  # noqa: E731
        keep(self.table(hunter))
        self.bounty(hunter.acctid, 100)
        keep(self.table(hunter))
        for who, amount in [('Zqnobody', '500'), ('ReadsDag', '500'), ('Young', '500'), ('Mark', '10'), ('Mark', '1900'), ('Zqmar', '500'), ('Zqmany', '500'), ('Mark', '500'), ('Mark', '1400')]:
            keep(self.set_bounty(hunter, who, amount))
        self.put(hunter.acctid, gold=1)
        keep(self.set_bounty(hunter, 'Mark', '500'))
        self.quota_spent(hunter)
        keep(self.table(hunter))
        self.assertEqual(1, len(self.bounties(mark)))
        for page, found in [('bank.php', pages), ('modules/dag/run.php', dag)]:
            lines_ = self.historical(page)
            self.assertGreater(len(lines_), 30, page)
            gone = [line for line in lines_ if not any(self.reads(line, words) for words in found) and line not in LABELS[page]]
            with self.subTest(page=page):
                self.assertEqual([], gone)

    def whole(self, login):
        """The bank, a press, Send Gold, who gets it, the loan and Dag, whole on whatever template is there."""
        client = self.customer(login, gold=1000, goldinbank=100)
        friend = self.neighbour(login + 'Friend', 'Yeoman Zqframe')
        body = self.bank(client)
        self.assertEqual('Deposit It All 1,000 gold', gold_button(body))
        self.assertIsNotNone(box(body))
        self.assertEqual(2, len(links(body)))
        body = self.press_box(client, body, '100')
        self.assertEqual('100 Gold Is in the Bank', answer(body)[0])
        self.assertIn('rz-paperform', self.show(client, 'bank.php?op=transfer', 'Send Gold'))
        self.assertEqual(['Send 20'], [row['button'] for row in people(self.search(client, 'Zqframe', '20'))])
        self.assertIn('bank-loan', self.show(client, 'bank.php?op=borrow', 'Take Out a Loan'))
        self.bounty(friend, 500)
        body = self.table(client)
        self.assertEqual(1, len(people(body)))
        self.assertIn('dag-contractname', body)
        self.assertIn('</footer>', body)

    def test_a_template_from_before_the_parts_these_pages_use(self):
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster', 44):
            self.whole('OlderBank')

    def test_the_safe_frame(self):
        with self.template('<!--!header--><html><!--!footer--></html>'):
            self.assertIn('rz-safe-frame', self.show(self.customer('SafeBank'), 'bank.php'))
            self.whole('SafeFrames')
        self.assertIn('refused', self.error_log.read_text())
        self.error_log.write_text('')


if __name__ == '__main__':
    unittest.main()
