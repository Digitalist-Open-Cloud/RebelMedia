describe('RebelMedia', function () {
    this.fixture = 'Piwik\\Plugins\\RebelMedia\\tests\\Fixtures\\SiteWithMedia';

    before(function () {
        testEnvironment.pluginsToLoad = ['RebelMedia'];
        testEnvironment.save();
    });

    async function open(idSite, selector, subcategory = 'General_Overview', date = '2024-03-05') {
        const params = `idSite=${idSite}&period=day&date=${date}`;
        await page.goto(`?module=CoreHome&action=index&${params}#?${params}&category=RebelMedia_Media&subcategory=${subcategory}`);
        await page.waitForSelector(selector);
        await page.waitForNetworkIdle();
    }

    function texts(selector) {
        return page.evaluate((one) => [...document.querySelectorAll(one)]
            .map((element) => element.innerText.replace(/\s+/g, ' ').trim()), selector);
    }

    function curveOfPicked() {
        return page.evaluate(() => document.querySelector('.rebelMediaCurve polyline.rebelMediaOne').getAttribute('points'));
    }

    it('should be in the menu with the icon of the plugin', async function () {
        await open(1, '.rebelMediaList tbody tr');

        const menu = await page.evaluate(() => {
            const category = document.querySelector('#secondNavBar .rebelMediaIcon').closest('li');
            // The first link is the one that opens the category for screen readers.
            return [...category.querySelectorAll('ul a')].map((link) => link.textContent.trim()).slice(1);
        });

        expect(menu).to.deep.equal(['Overview', 'Right now', 'Video', 'Audio', 'Table']);
    });

    it('should tell how many of 100 pressed play and stayed', async function () {
        expect(await texts('.rebelMediaTile')).to.deep.equal([
            '80 of 100 who saw a video or recording pressed play',
            '25 of 100 who pressed play were there halfway',
            '25 of 100 who pressed play were there at the end',
        ]);
    });

    it('should name the video that is seen and not played, and the ones that lose and keep their viewers', async function () {
        expect(await texts('.rebelMediaSay p')).to.deep.equal([
            '"How to apply for a building permit" was seen 3 times and played in 67% of them.',
            '"The podcast" loses viewers fastest: 50% are gone before a tenth of it.',
            '"How to apply for a building permit" keeps the most: 50% are there at the end.',
        ]);
    });

    it('should have a row for each video and recording', async function () {
        expect(await texts('.rebelMediaList tbody tr')).to.deep.equal([
            'How to apply for a building permit Video · 3:20 3 67% 2 2:30 50%',
            'The podcast Audio · 10:00 2 100% 2 3:00 0%',
        ]);
    });

    it('should draw the curve of the most seen video and of the row that is picked', async function () {
        expect(await texts('.rebelMediaPicked')).to.deep.equal(['How to apply for a building permit']);
        expect(await texts('.rebelMediaPickedFacts')).to.deep.equal(['Those who play it press play 0:06 after they see it, on average. 50% of the plays were in full screen.']);
        await page.waitForSelector('.rebelMediaSizes tbody tr');
        expect(await texts('.rebelMediaSizes tbody tr')).to.deep.equal(['1280x720 1', '1920x1080 1']);
        const first = await curveOfPicked();

        await page.click('.rebelMediaList tbody tr:nth-child(2)');

        expect(await texts('.rebelMediaPicked')).to.deep.equal(['The podcast']);
        expect(await curveOfPicked()).to.not.equal(first);
    });

    it('should show the pages the picked recording is on and its plays over time', async function () {
        await page.waitForSelector('.rebelMediaBars rect');
        await page.waitForNetworkIdle();

        expect(await texts('.rebelMediaPickedName')).to.deep.equal(['The podcast']);
        expect(await texts('.rebelMediaPages tbody tr')).to.deep.equal(['http://example.org/watch 2 100% 2']);
        expect(await texts('.rebelMediaDevices tbody tr')).to.deep.equal(['Desktop 2 100% 2']);
        const bars = await page.evaluate(() => [...document.querySelectorAll('.rebelMediaBars rect title')].map((title) => title.textContent));
        expect(bars.length).to.equal(12);
        expect(bars.slice(-2)).to.deep.equal(['2024-03-04: 0', '2024-03-05: 2']);
    });

    it('should have a page of the videos alone, with how many play in full screen', async function () {
        await open(1, '.rebelMediaList tbody tr', 'RebelMedia_Video');

        expect(await texts('.rebelMediaList tbody tr td:first-child')).to.deep.equal(['How to apply for a building permit 3:20']);
        expect((await texts('.rebelMediaTile'))[0]).to.equal('67 of 100 who saw a video pressed play');
        expect((await texts('.rebelMediaTile'))[3]).to.equal('50 of 100 plays were in full screen');
        expect((await texts('.rebelMediaList thead th'))[6]).to.equal('In full screen');
        expect((await texts('.rebelMediaList tbody tr td:nth-child(7)'))).to.deep.equal(['50%']);
    });

    it('should have a page of the recordings alone, with the time they were listened to', async function () {
        await open(1, '.rebelMediaList tbody tr', 'RebelMedia_Audio');

        expect(await texts('.rebelMediaList tbody tr td:first-child')).to.deep.equal(['The podcast 10:00']);
        expect((await texts('.rebelMediaTile'))[3]).to.equal('6:00 listened to in total');
        expect((await texts('.rebelMediaList thead th'))[6]).to.equal('Time played, total');
        expect((await texts('.rebelMediaList tbody tr td:nth-child(7)'))).to.deep.equal(['6:00']);
    });

    it('should show the viewers of a broadcast by the clock and not its parts', async function () {
        await open(1, '.rebelMediaClock svg', 'RebelMedia_Video', '2024-03-04');

        expect(await texts('.rebelMediaClockTiles .rebelMediaTile')).to.deep.equal([
            '3 watched at the most, at 10:11', '3 watched some of it', '10:00 watched on average',
        ]);
        const viewers = await page.evaluate(() => [...document.querySelectorAll('.rebelMediaClock circle title')].map((title) => title.textContent));
        expect(viewers.length).to.equal(25);
        expect([viewers[0], viewers[10], viewers[24]]).to.deep.equal(['10:01: 2 watching', '10:11: 3 watching', '10:25: 2 watching']);
        expect(await page.evaluate(() => document.querySelector('.rebelMediaStill').offsetParent)).to.equal(null);
    });

    it('should have a page of what is played right now, that says so when nothing is', async function () {
        await open(1, '.rebelMediaNow .rebelMediaTile', 'RebelMedia_RightNow');

        expect(await texts('.rebelMediaNow .rebelMediaTile')).to.deep.equal([
            '0 are playing something right now', '0 plays started in the last 30 minutes', '0 videos and recordings are playing',
        ]);
        expect(await page.evaluate(() => document.querySelectorAll('.rebelMediaNow .rebelMediaBars rect').length)).to.equal(30);
        expect(await texts('.rebelMediaNow .rebelMediaHint')).to.deep.equal(['Nothing has been played in the last 30 minutes.']);
    });

    it('should have the videos and recordings as a table of Matomo, with the pages under a row', async function () {
        const params = 'idSite=1&period=day&date=2024-03-05';
        await page.goto(`?module=CoreHome&action=index&${params}#?${params}&category=RebelMedia_Media&subcategory=RebelMedia_Table`);
        await page.waitForSelector('table.dataTable tbody tr');
        await page.waitForNetworkIdle();

        expect(await texts('table.dataTable thead th')).to.deep.equal([
            'Video or recording', 'Kind', 'Length', 'Seen', 'Played', 'Plays', 'Time before play, average', 'Time played, average', 'There at the end',
        ]);
        expect(await texts('table.dataTable tbody tr')).to.deep.equal([
            'How to apply for a building permit Video 3 min 20s 3 66.67% 2 6s 2 min 30s 50%',
            'The podcast Audio 10 min 0s 2 100% 2 0s 3 min 0s 0%',
        ]);

        await page.click('table.dataTable tbody tr.subDataTable:first-child td.label');
        await page.waitForSelector('table.dataTable tbody tr.subDataTableContainer td.label, table.dataTable tr[class*="level1"]');
        await page.waitForNetworkIdle();
        expect((await texts('table.dataTable tbody tr')).join(' | ')).to.contain('http://example.org/watch 3 66.67% 2');
    });

    it('should say so when a website has no videos or recordings', async function () {
        await open(2, '.rebelMediaHint');

        expect(await texts('.rebelMediaHint')).to.deep.equal(['There is no data for this report.']);
        expect(await page.evaluate(() => document.querySelector('.rebelMediaReport').offsetParent)).to.equal(null);
    });
});
