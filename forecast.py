import sys
import json
import numpy as np
import mysql.connector
from datetime import datetime, timedelta
from sklearn.linear_model import LinearRegression
import warnings
import traceback

try:
    from lstm_model import get_lstm_forecast
    LSTM_AVAILABLE = True
except ImportError:
    LSTM_AVAILABLE = False

warnings.filterwarnings('ignore')

MYSQL_CONFIG = {
    'host': 'localhost',
    'user': 'root',
    'password': '',
    'database': 'moex_data',
    'charset': 'utf8mb4',
    'use_unicode': True
}

def get_all_historical_data(ticker):
    try:
        conn = mysql.connector.connect(**MYSQL_CONFIG)
        cursor = conn.cursor(dictionary=True)
        
        query = """
            SELECT trade_date, close_price 
            FROM stock_prices 
            WHERE ticker = %s 
            ORDER BY trade_date ASC
        """
        cursor.execute(query, (ticker,))
        rows = cursor.fetchall()
        cursor.close()
        conn.close()
        
        if not rows or len(rows) < 10:
            return None
        
        dates = []
        prices = []
        
        for row in rows:
            if row['close_price'] is not None:
                if hasattr(row['trade_date'], 'strftime'):
                    dates.append(row['trade_date'].strftime('%Y-%m-%d'))
                else:
                    dates.append(str(row['trade_date']))
                prices.append(float(row['close_price']))
        
        if len(prices) < 10:
            return None
        
        return {'dates': dates, 'prices': prices, 'count': len(prices)}
        
    except Exception as e:
        return None

def calculate_returns(prices):
    if len(prices) < 2:
        return np.array([0]), np.array(prices)
    S = np.array(prices)
    R = np.array([(S[i+1] - S[i]) / S[i] if S[i] != 0 else 0 for i in range(len(S)-1)])
    return S, R

def fit_trend(prices):
    if len(prices) < 2:
        return np.array(prices), 0, 0, 0
    
    t = np.arange(len(prices)).reshape(-1, 1)
    S = np.array(prices)
    
    model = LinearRegression()
    model.fit(t, S)
    
    trend = model.predict(t)
    r2 = model.score(t, S)
    
    return trend, model.intercept_, model.coef_[0], r2

def calculate_acf(x, max_lag):
    if len(x) < 2:
        return np.array([1.0] + [0] * max_lag)
    
    x = np.array(x)
    x = x - np.mean(x)
    acf = []
    n = len(x)
    
    for lag in range(max_lag + 1):
        if lag == 0:
            acf.append(1.0)
        else:
            if lag < n:
                cov = np.sum(x[:n-lag] * x[lag:]) / n
                var = np.var(x)
                acf.append(cov / var if var != 0 else 0)
            else:
                acf.append(0)
    
    return np.array(acf)

def estimate_ar_parameters(r):
    if len(r) > 2:
        denom = (1 - r[1]**2) if (1 - r[1]**2) != 0 else 1
        alpha1 = r[1] * (1 - r[2]) / denom
        alpha2 = (r[2] - r[1]**2) / denom
    else:
        alpha1, alpha2 = 0, 0
    
    return alpha1, alpha2

def calculate_rmse(y_true, y_pred):
    n = len(y_true)
    if n == 0:
        return 0
    
    mse = np.mean((y_true - y_pred) ** 2)
    rmse = np.sqrt(mse)
    return rmse

def forecast_arma(prices, forecast_days=7):
    if len(prices) < 10:
        return None, None
    
    try:
        t = np.arange(len(prices))
        trend_coeffs = np.polyfit(t, prices, 1)
        trend = np.polyval(trend_coeffs, t)
        X = prices - trend
        a, b = trend_coeffs[1], trend_coeffs[0]
        
        r_acf = calculate_acf(X, 5)
        
        alpha1, alpha2 = estimate_ar_parameters(r_acf)
        
        X_pred = list(X)
        for i in range(forecast_days):
            if len(X_pred) >= 2:
                next_val = alpha1 * X_pred[-1] + alpha2 * X_pred[-2]
            else:
                next_val = 0
            X_pred.append(next_val)
        
        last_t = len(prices)
        future_t = np.arange(last_t, last_t + forecast_days)
        trend_future = a + b * future_t
        
        forecast_prices = trend_future + X_pred[last_t:]
        
        val_size = max(1, len(prices) // 10)
        train_prices = prices[:-val_size]
        val_prices = prices[-val_size:]
        
        if len(val_prices) > 0:
            t_train = np.arange(len(train_prices))
            trend_coeffs_train = np.polyfit(t_train, train_prices, 1)
            trend_train = np.polyval(trend_coeffs_train, t_train)
            X_train = train_prices - trend_train
            a_train, b_train = trend_coeffs_train[1], trend_coeffs_train[0]
            
            r_acf_train = calculate_acf(X_train, 5)
            alpha1_train, alpha2_train = estimate_ar_parameters(r_acf_train)
            
            X_pred_train = list(X_train)
            for i in range(len(val_prices)):
                if len(X_pred_train) >= 2:
                    next_val = alpha1_train * X_pred_train[-1] + alpha2_train * X_pred_train[-2]
                else:
                    next_val = 0
                X_pred_train.append(next_val)
            
            last_t_train = len(train_prices)
            future_t_train = np.arange(last_t_train, last_t_train + len(val_prices))
            trend_future_train = a_train + b_train * future_t_train
            
            val_forecast = trend_future_train + X_pred_train[last_t_train:]
            
            rmse = np.sqrt(np.mean((val_prices - val_forecast) ** 2))
        else:
            rmse = 0
        
        return forecast_prices, rmse
        
    except Exception as e:
        return None, None

def linear_extrapolation(prices, forecast_days=7):
    n = len(prices)
    t = np.arange(n).reshape(-1, 1)
    S = np.array(prices)
    
    model = LinearRegression()
    model.fit(t, S)
    
    future_t = np.arange(n, n + forecast_days).reshape(-1, 1)
    forecast_prices = model.predict(future_t)
    
    train_pred = model.predict(t)
    rmse = calculate_rmse(S, train_pred)
    
    return forecast_prices, rmse

def main():
    if len(sys.argv) < 4:
        print(json.dumps({'success': False, 'message': 'Недостаточно аргументов'}, ensure_ascii=False))
        return
    
    ticker = sys.argv[1]
    forecast_days = int(sys.argv[2])
    model_type = sys.argv[3]
    
    hist_data = get_all_historical_data(ticker)
    
    if hist_data is None:
        print(json.dumps({'success': False, 'message': f'Не удалось получить исторические данные для {ticker}'}, ensure_ascii=False))
        return
    
    prices = hist_data['prices']
    
    try:
        last_date = datetime.strptime(hist_data['dates'][-1], '%Y-%m-%d')
    except:
        last_date = datetime.now()
    
    forecast_dates = []
    for i in range(1, forecast_days + 1):
        forecast_dates.append((last_date + timedelta(days=i)).strftime('%Y-%m-%d'))
    
    forecast_prices = None
    rmse = None
    model_used = model_type
    
    if model_type == 'arma':
        forecast_prices, rmse = forecast_arma(prices, forecast_days)
        if forecast_prices is None:
            forecast_prices, rmse = linear_extrapolation(prices, forecast_days)
            model_used = 'linear'
    
    else:
        if LSTM_AVAILABLE:
            try:
                from lstm_model import get_lstm_forecast
                forecast_prices, mse = get_lstm_forecast(ticker, prices, forecast_days)
                rmse = np.sqrt(mse) if mse > 0 else 0
            except Exception as e:
                forecast_prices, rmse = linear_extrapolation(prices, forecast_days)
                model_used = 'linear'
        else:
            forecast_prices, rmse = linear_extrapolation(prices, forecast_days)
            model_used = 'linear'
    
    if model_used == 'arma':
        display_model = 'ARMA(2,2)'
    elif model_used == 'lstm':
        display_model = 'LSTM'
    else:
        display_model = 'Линейная экстраполяция'
    
    result = {
        'success': True,
        'data': {
            'ticker': ticker,
            'model': display_model,
            'historical': hist_data,
            'forecast': {
                'dates': forecast_dates,
                'prices': [float(round(p, 2)) for p in forecast_prices]
            },
            'metrics': {
                'rmse': round(float(rmse), 4) if rmse is not None else 0
            }
        }
    }
    
    print(json.dumps(result, ensure_ascii=False))

if __name__ == '__main__':
    try:
        main()
    except Exception as e:
        error_result = {
            'success': False,
            'message': f'Критическая ошибка: {str(e)}',
            'traceback': traceback.format_exc()
        }
        print(json.dumps(error_result, ensure_ascii=False))