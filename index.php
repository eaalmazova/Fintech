<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MOEX Аналитика</title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.plot.ly/plotly-latest.min.js"></script>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>MOEX Аналитика</h1>
        </div>
        
        <div class="services-nav">
            <button class="service-btn active" onclick="showService('main')">Данные MOEX</button>
            <button class="service-btn" onclick="showService('forecast')">Прогноз цен</button>
            <button class="service-btn" onclick="showService('portfolio_min')">Портфель мин. риска</button>
            <button class="service-btn" onclick="showService('portfolio_max')">Портфель макс. доходности</button>
        </div>
        
        <div id="loadingState" class="loading-state" style="display: none;">
            <div class="loader"></div>
            <h2>Загрузка данных</h2>
            <p id="loadMessage">Подготовка к загрузке</p>
            <div class="progress-bar">
                <div id="progressFill" class="progress-fill" style="width: 0%"></div>
            </div>
        </div>
        
        <div id="errorState" class="error-state" style="display: none;">
            <div class="error-icon">X</div>
            <h2>Ошибка</h2>
            <p id="errorMessage"></p>
            <button onclick="retryLoad()" class="retry-btn">Повторить</button>
        </div>
        
        <div id="mainService" class="service-content active">
            <div class="stats-grid" id="statsContainer"></div>
            
            <div class="download-form">
                <h3 class="form-title">Загрузка данных с MOEX</h3>
                <div class="form-row">
                    <div class="form-group">
                        <label for="loadPeriod">Период загрузки (дней):</label>
                        <select id="loadPeriod" class="form-select">
                            <option value="30">30 дней</option>
                            <option value="50" selected>50 дней</option>
                            <option value="75">75 дней</option>
                            <option value="100">100 дней</option>
                            <option value="150">150 дней</option>
                            <option value="200">200 дней</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label> </label>
                        <button onclick="loadDataWithPeriod()" class="btn-primary" id="loadDataBtn">Загрузить данные</button>
                    </div>
                </div>
            </div>
            
            <h2 class="section-title">Список компаний и средние цены</h2>
            <div class="companies-grid" id="companiesContainer"></div>
        </div>
        
        <div id="forecastService" class="service-content">
            <h2 class="section-title">Прогнозирование цен акций</h2>
            
            <div class="service-controls">
                <div class="form-row">
                    <div class="form-group">
                        <label for="forecastTicker">Выберите акцию:</label>
                        <select id="forecastTicker" class="form-select">
                            <option value="SBER">Сбербанк (SBER)</option>
                            <option value="GAZP">Газпром (GAZP)</option>
                            <option value="LKOH">Лукойл (LKOH)</option>
                            <option value="MGNT">Магнит (MGNT)</option>
                            <option value="ROSN">Роснефть (ROSN)</option>
                            <option value="NVTK">Новатэк (NVTK)</option>
                            <option value="TATN">Татнефть (TATN)</option>
                            <option value="CHMF">Северсталь (CHMF)</option>
                            <option value="GMKN">Норникель (GMKN)</option>
                            <option value="SNGS">Сургутнефтегаз (SNGS)</option>
                            <option value="VTBR">ВТБ (VTBR)</option>
                            <option value="MOEX">Мосбиржа (MOEX)</option>
                            <option value="PLZL">Полюс (PLZL)</option>
                            <option value="ALRS">Алроса (ALRS)</option>
                            <option value="RTKM">Ростелеком (RTKM)</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="forecastDays">Период прогноза (дней):</label>
                        <input type="number" id="forecastDays" min="1" max="30" value="7" class="form-input">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="forecastModel">Модель прогнозирования:</label>
                        <select id="forecastModel" class="form-select">
                            <option value="arma">ARMA(2,2)</option>
                            <option value="lstm">LSTM</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label> </label>
                        <button onclick="runForecast()" class="btn-primary">Построить прогноз</button>
                    </div>
                </div>
            </div>
            
            <div id="forecastResult" style="display: none;">
                <div class="result-card">
                    <h3>Результаты прогнозирования</h3>
                    <div id="forecastChart" style="width:100%; height:400px;"></div>
                    
                    <div class="metrics-grid">
                        <div class="metric-item">
                            <span class="metric-label">Модель:</span>
                            <span class="metric-value" id="forecastModelDisplay"></span>
                        </div>
                        <div class="metric-item">
                            <span class="metric-label">RMSE:</span>
                            <span class="metric-value" id="forecastRMSE"></span>
                        </div>
                    </div>
                    
                    <div id="forecastTable" class="data-table"></div>
                </div>
            </div>
        </div>
        
        <div id="portfolioMinService" class="service-content">
            <div class="coming-soon">
                <h2 class="coming-soon-title">Портфель минимального риска</h2>
                <p class="coming-soon-text">Данный раздел находится в разработке. Мы добавим его в MVP</p>
            </div>
        </div>
        
        <div id="portfolioMaxService" class="service-content">
            <div class="coming-soon">
                <h2 class="coming-soon-title">Портфель максимальной доходности</h2>
                <p class="coming-soon-text">Данный раздел находится в разработке. Мы добавим его в MVP</p>
            </div>
        </div>
    </div>
    
    <script>
    let checkInterval = null;
    let companiesList = [];
    let currentLoadPeriod = 50;
    
    document.addEventListener('DOMContentLoaded', function() {
        checkData();
        loadCompaniesList();
        initTickersSelection();
    });
    
    function showService(service) {
        document.querySelectorAll('.service-content').forEach(el => {
            el.classList.remove('active');
        });
        document.querySelectorAll('.service-btn').forEach(el => {
            el.classList.remove('active');
        });
        if (service === 'main') {
            document.getElementById('mainService').classList.add('active');
            document.querySelectorAll('.service-btn')[0].classList.add('active');
            loadStats();
            loadCompanies();
        } else if (service === 'forecast') {
            document.getElementById('forecastService').classList.add('active');
            document.querySelectorAll('.service-btn')[1].classList.add('active');
            document.getElementById('statsContainer').innerHTML = '';
            document.getElementById('companiesContainer').innerHTML = '';
            document.getElementById('dataPeriodInfo').innerHTML = '';
        } else if (service === 'portfolio_min') {
            document.getElementById('portfolioMinService').classList.add('active');
            document.querySelectorAll('.service-btn')[2].classList.add('active');
            document.getElementById('statsContainer').innerHTML = '';
            document.getElementById('companiesContainer').innerHTML = '';
            document.getElementById('dataPeriodInfo').innerHTML = '';
        } else if (service === 'portfolio_max') {
            document.getElementById('portfolioMaxService').classList.add('active');
            document.querySelectorAll('.service-btn')[3].classList.add('active');
            document.getElementById('statsContainer').innerHTML = '';
            document.getElementById('companiesContainer').innerHTML = '';
            document.getElementById('dataPeriodInfo').innerHTML = '';
        }
    }
    
    function loadCompaniesList() {
        fetch('backend.php?action=get_companies')
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    companiesList = data.data;
                    initTickersSelection();
                }
            })
            .catch(error => console.error('Ошибка:', error));
    }
    
    function initTickersSelection() {
        if (companiesList.length === 0) return;
        
        let minHtml = '';
        let maxHtml = '';
        
        companiesList.forEach(company => {
            minHtml += `
                <label class="ticker-checkbox">
                    <input type="checkbox" name="minRiskTicker" value="${company.ticker}">
                    <span class="ticker-code">${company.ticker}</span>
                    <span class="company-name">${company.name}</span>
                </label>
            `;
            
            maxHtml += `
                <label class="ticker-checkbox">
                    <input type="checkbox" name="maxRiskTicker" value="${company.ticker}">
                    <span class="ticker-code">${company.ticker}</span>
                    <span class="company-name">${company.name}</span>
                </label>
            `;
        });
        
        document.getElementById('minRiskTickers').innerHTML = minHtml;
        document.getElementById('maxRiskTickers').innerHTML = maxHtml;
    }
    
    function checkData() {
        fetch('backend.php?action=check_data')
            .then(r => r.json())
            .then(d => {
                if (d.has_data) {
                    fetch('backend.php?action=get_load_info')
                        .then(r => r.json())
                        .then(info => {
                            if (info.success) {
                                currentPeriod = info.data.period || 50;
                                document.getElementById('periodInfo').innerText = 'за ' + currentPeriod + ' дней (' + info.data.records + ' записей)';
                            }
                            showMainContent();
                            loadStats();
                            loadCompaniesDisplay();
                        })
                        .catch(() => {
                            showMainContent();
                            loadStats();
                            loadCompaniesDisplay();
                        });
                } else {
                    document.getElementById('loading').style.display = 'none';
                    document.getElementById('error').style.display = 'none';
                    document.getElementById('mainTab').style.display = 'block';
                    
                    document.getElementById('stats').innerHTML = `
                        <div class="stat">
                            <div class="stat-val">0</div>
                            <div>Компаний</div>
                        </div>
                        <div class="stat">
                            <div class="stat-val">0</div>
                            <div>Записей</div>
                        </div>
                        <div class="stat">
                            <div class="stat-val">—</div>
                            <div>Первая дата</div>
                        </div>
                        <div class="stat">
                            <div class="stat-val">—</div>
                            <div>Последняя дата</div>
                        </div>
                    `;
                    
                    document.getElementById('companies').innerHTML = '<p style="text-align:center; padding:40px; color:#5f6b7a; grid-column:1/-1;">Нет данных. Нажмите "Загрузить"</p>';
                    document.getElementById('periodInfo').innerText = 'нет данных';
                    
                    loadCompanies();
                }
            })
            .catch(e => {
                console.log('Ошибка fetch:', e);
                document.getElementById('loading').style.display = 'none';
                document.getElementById('mainTab').style.display = 'none';
                document.getElementById('error').style.display = 'block';
                document.getElementById('errorMsg').innerText = 'Не удалось подключиться к серверу';
            });
    }

    function showMainContent() {
        if (checkInterval) {
            clearInterval(checkInterval);
            checkInterval = null;
        }
        
        document.getElementById('loadingState').style.display = 'none';
        document.getElementById('errorState').style.display = 'none';
        
        loadStats();
        loadCompanies();
    }

    function loadStats() {
        fetch('backend.php?action=get_stats')
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    renderStats(data.data);
                }
            })
            .catch(error => console.error('Ошибка загрузки статистики:', error));
    }
    
    function loadCompanies() {
        fetch('backend.php?action=get_companies')
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    renderCompanies(data.data);
                }
            })
            .catch(error => console.error('Ошибка загрузки компаний:', error));
    }
    
    function renderStats(stats) {
        const container = document.getElementById('statsContainer');
        
        container.innerHTML = `
            <div class="stat-card">
                <div class="stat-value">${stats.companies || 0}</div>
                <div class="stat-label">Компаний загружено</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-value">${(stats.total_records || 0).toLocaleString()}</div>
                <div class="stat-label">Всего записей</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-value">${stats.first_date || 'Н/Д'}</div>
                <div class="stat-label">Первая дата</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-value">${stats.last_date || 'Н/Д'}</div>
                <div class="stat-label">Последняя дата</div>
            </div>
        `;
    }
    
    function renderCompanies(companies) {
        const container = document.getElementById('companiesContainer');
        
        let html = '';
        companies.forEach(company => {
            html += `
                <div class="company-card">
                    <div class="company-info">
                        <h3>${company.name}</h3>
                        <div class="ticker">${company.ticker}</div>
                    </div>
                    <div class="company-prices">
                        <div class="avg-price">${company.avg_price.toFixed(2)} руб</div>
                        <div class="last-price">
                            последняя: <span>${company.last_price.toFixed(2)} руб</span>
                            ${company.last_date ? `<br><small>${company.last_date}</small>` : ''}
                        </div>
                    </div>
                </div>
            `;
        });
        
        container.innerHTML = html;
    }
    
    function showLoading() {
        document.getElementById('loadingState').style.display = 'block';
        document.getElementById('mainService').style.display = 'none';
        document.getElementById('errorState').style.display = 'none';
    }
    
    function showError(message) {
        if (checkInterval) {
            clearInterval(checkInterval);
            checkInterval = null;
        }
        
        document.getElementById('loadingState').style.display = 'none';
        document.getElementById('mainService').style.display = 'none';
        document.getElementById('errorState').style.display = 'block';
        document.getElementById('errorMessage').textContent = message;
    }

    function loadDataWithPeriod() {
        const period = document.getElementById('loadPeriod').value;
        currentLoadPeriod = period;
        
        if (!confirm(`Загрузить данные за ${period} дней? Это может занять некоторое время.`)) {
            return;
        }
        
        showLoading();
        
        const messageEl = document.getElementById('loadMessage');
        const fillEl = document.getElementById('progressFill');
        
        messageEl.textContent = 'Очистка старых данных';
        fillEl.style.width = '10%';
        
        fetch('backend.php?action=clear_data', {
            method: 'POST'
        })
        .then(response => response.json())
        .then(data => {
            console.log('Clear data response:', data);
            
            messageEl.textContent = `Загрузка данных за ${period} дней`;
            fillEl.style.width = '20%';
            
            return fetch('backend.php?action=load_data_with_period', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    period: parseInt(period)
                })
            });
        })
        .then(response => response.json())
        .then(data => {
            console.log('Load data response:', data);
            
            if (data.success) {
                messageEl.textContent = `Загрузка данных с MOEX за ${period} дней`;
                fillEl.style.width = '30%';
                startStatusChecking();
            } else {
                showError(data.message || 'Не удалось запустить загрузчик');
            }
        })
        .catch(error => {
            console.error('Ошибка:', error);
            showError('Не удалось запустить загрузку');
        });
    }

    
    function startLoading() {
        const messageEl = document.getElementById('loadMessage');
        const fillEl = document.getElementById('progressFill');
        
        messageEl.textContent = 'Запуск загрузчика';
        fillEl.style.width = '10%';
        
        fetch('backend.php?action=load_data', {
            method: 'POST'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                messageEl.textContent = 'Загрузка данных с MOEX. Это может занять некоторое время';
                fillEl.style.width = '30%';
                startStatusChecking();
            } else {
                showError(data.message || 'Не удалось запустить загрузчик');
            }
        })
        .catch(error => {
            console.error('Ошибка:', error);
            showError('Не удалось запустить загрузку');
        });
    }
    
    function startStatusChecking() {
        const messageEl = document.getElementById('loadMessage');
        const fillEl = document.getElementById('progressFill');
        
        if (checkInterval) {
            clearInterval(checkInterval);
        }
        
        checkInterval = setInterval(() => {
            fetch('backend.php?action=check_load_status')
                .then(response => response.json())
                .then(data => {
                    console.log('Status check:', data);
                    
                    if (data.tickers) {
                        const percent = Math.round((data.tickers / data.expected_tickers) * 100);
                        fillEl.style.width = percent + '%';
                        messageEl.textContent = `Загружено ${data.tickers} из ${data.expected_tickers} компаний (${data.records} записей)`;
                    } else {
                        const currentWidth = parseInt(fillEl.style.width) || 30;
                        if (currentWidth < 80) {
                            fillEl.style.width = (currentWidth + 2) + '%';
                        }
                        
                        if (data.records > 0) {
                            messageEl.textContent = `Загружено ${data.records} записей`;
                        }
                    }
                    
                    if (data.is_completed || (data.tickers && data.tickers >= data.expected_tickers)) {
                        messageEl.textContent = 'Загрузка завершена';
                        fillEl.style.width = '100%';
                        
                        clearInterval(checkInterval);
                        checkInterval = null;
                        
                        setTimeout(() => {
                            document.getElementById('loadingState').style.display = 'none';
                            document.getElementById('mainService').style.display = 'block';
                            
                            loadStats();
                            loadCompanies();
                        }, 1000);
                    }
                })
                .catch(error => {
                    console.error('Ошибка проверки статуса:', error);
                });
        }, 2000);
    }
    
    function retryLoad() {
        showLoading();
        startLoading();
    }
    
    function runForecast() {
        const ticker = document.getElementById('forecastTicker').value;
        const days = document.getElementById('forecastDays').value;
        const model = document.getElementById('forecastModel').value;
        
        document.getElementById('loadingState').style.display = 'block';
        document.getElementById('forecastResult').style.display = 'none';
        
        fetch('backend.php?action=run_forecast', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                ticker: ticker,
                days: parseInt(days),
                model: model
            })
        })
        .then(response => response.json())
        .then(data => {
            document.getElementById('loadingState').style.display = 'none';
            
            if (data.success) {
                displayForecastResult(data.data, model);
            } else {
                alert('Ошибка: ' + data.message);
            }
        })
        .catch(error => {
            document.getElementById('loadingState').style.display = 'none';
            alert('Ошибка при выполнении прогноза');
            console.error(error);
        });
    }

    function displayForecastResult(data) {
        document.getElementById('forecastResult').style.display = 'block';
        
        document.getElementById('forecastModelDisplay').textContent = data.model;
        
        if (data.metrics.rmse !== undefined) {
            document.getElementById('forecastRMSE').textContent = data.metrics.rmse.toFixed(4);
        } else if (data.metrics.mse !== undefined) {
            document.getElementById('forecastRMSE').textContent = Math.sqrt(data.metrics.mse).toFixed(4);
        } else {
            document.getElementById('forecastRMSE').textContent = '0';
        }
        
        const trace1 = {
            x: data.historical.dates,
            y: data.historical.prices,
            mode: 'lines+markers',
            name: 'Исторические цены',
            line: {color: '#00CED1', width: 2}
        };
        
        const trace2 = {
            x: data.forecast.dates,
            y: data.forecast.prices,
            mode: 'lines+markers',
            name: 'Прогноз',
            line: {color: '#FF4500', width: 2, dash: 'dash'}
        };
        
        const layout = {
            title: `Прогноз цен для ${data.ticker} (${data.model})`,
            xaxis: {title: 'Дата'},
            yaxis: {title: 'Цена (руб)'},
            hovermode: 'x unified'
        };
        
        Plotly.newPlot('forecastChart', [trace1, trace2], layout);
        
        let tableHtml = '<table class="forecast-table"><tr><th>Дата</th><th>Прогнозная цена</th></tr>';
        
        for (let i = 0; i < data.forecast.dates.length; i++) {
            tableHtml += `<tr>
                <td>${data.forecast.dates[i]}</td>
                <td>${data.forecast.prices[i].toFixed(2)} руб</td>
            </tr>`;
        }
        
        tableHtml += '</table>';
        document.getElementById('forecastTable').innerHTML = tableHtml;
    }
    </script>

    <footer class="footer">
        <p>Алмазова Елизавета, 2026</p>
    </footer>
</body>
</html>