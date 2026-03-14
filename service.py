import sys
import requests
import mysql.connector
from mysql.connector import Error
import pandas as pd
from datetime import datetime, timedelta
import time
import traceback

if sys.platform == 'win32':
    import codecs
    sys.stdout = codecs.getwriter('utf-8')(sys.stdout.buffer)
    sys.stderr = codecs.getwriter('utf-8')(sys.stderr.buffer)

MYSQL_CONFIG = {
    'host': 'localhost',
    'user': 'root',
    'password': '',
    'database': 'moex_data',
    'connection_timeout': 60,
    'charset': 'utf8mb4',
    'use_unicode': True
}

TICKERS = [
    'SBER', 'GAZP', 'LKOH', 'MGNT', 'ROSN',
    'NVTK', 'TATN', 'CHMF', 'GMKN', 'SNGS',
    'VTBR', 'MOEX', 'PLZL', 'ALRS', 'RTKM'
]

COMPANY_NAMES = {
    'SBER': 'Сбербанк',
    'GAZP': 'Газпром',
    'LKOH': 'Лукойл',
    'MGNT': 'Магнит',
    'ROSN': 'Роснефть',
    'NVTK': 'Новатэк',
    'TATN': 'Татнефть',
    'CHMF': 'Северсталь',
    'GMKN': 'Норникель',
    'SNGS': 'Сургутнефтегаз',
    'VTBR': 'ВТБ',
    'MOEX': 'Мосбиржа',
    'PLZL': 'Полюс',
    'ALRS': 'Алроса',
    'RTKM': 'Ростелеком'
}

def update_load_status(conn, status, records=0, period=50):
    try:
        cursor = conn.cursor()
        
        cursor.execute("SELECT id FROM load_status WHERE status = 'pending' ORDER BY id DESC LIMIT 1")
        result = cursor.fetchone()
        
        if result:
            if status == 'completed':
                cursor.execute("UPDATE load_status SET status = %s, completed_at = NOW(), records_count = %s WHERE id = %s", (status, records, result[0]))
            elif status == 'error':
                cursor.execute("UPDATE load_status SET status = 'error', completed_at = NOW() WHERE id = %s", (result[0],))
        else:
            cursor.execute("INSERT INTO load_status (status, records_count) VALUES (%s, %s)", (status, records))
        
        conn.commit()
        cursor.close()
    except Error as e:
        pass

def fetch_ticker_data(ticker, days_back=50):
    till_date = datetime.now().date()
    from_date = till_date - timedelta(days=days_back)
    
    url = f'https://iss.moex.com/iss/history/engines/stock/markets/shares/boards/TQBR/securities/{ticker}.json'
    
    params = {
        'from': from_date.strftime('%Y-%m-%d'),
        'till': till_date.strftime('%Y-%m-%d'),
        'start': 0
    }
    
    all_data = []
    
    try:
        while True:
            response = requests.get(url, params=params, timeout=30)
            response.raise_for_status()
            data = response.json()
            
            if 'history' not in data:
                break
                
            columns = data['history']['columns']
            rows = data['history']['data']
            
            if not rows:
                break
            
            df_chunk = pd.DataFrame(rows, columns=columns)
            
            for col in ['OPEN', 'HIGH', 'LOW', 'CLOSE', 'VOLUME']:
                if col in df_chunk.columns:
                    df_chunk[col] = pd.to_numeric(df_chunk[col], errors='coerce')
            
            all_data.append(df_chunk)
            
            if len(rows) < 100:
                break
                
            params['start'] += 100
            time.sleep(0.5)
        
        if not all_data:
            return None
            
        final_df = pd.concat(all_data, ignore_index=True)
        
        final_df.rename(columns={
            'TRADEDATE': 'trade_date',
            'OPEN': 'open_price',
            'HIGH': 'high_price',
            'LOW': 'low_price',
            'CLOSE': 'close_price',
            'VOLUME': 'volume'
        }, inplace=True)
        
        final_df['trade_date'] = pd.to_datetime(final_df['trade_date']).dt.date
        
        final_df['avg_price'] = (final_df['high_price'] + final_df['low_price']) / 2
        
        final_df['ticker'] = ticker
        final_df['company_name'] = COMPANY_NAMES.get(ticker, ticker)
        
        final_df = final_df.dropna(subset=['open_price', 'high_price', 'low_price', 'close_price'], how='all')
        
        return final_df
        
    except Exception as e:
        return None

def save_ticker_to_mysql(conn, df, ticker):
    if df is None or df.empty:
        return 0
    
    try:
        cursor = conn.cursor()
        saved_count = 0
        error_count = 0
        
        for idx, row in df.iterrows():
            try:
                open_price = float(row['open_price']) if pd.notna(row['open_price']) else None
                high_price = float(row['high_price']) if pd.notna(row['high_price']) else None
                low_price = float(row['low_price']) if pd.notna(row['low_price']) else None
                close_price = float(row['close_price']) if pd.notna(row['close_price']) else None
                avg_price = float(row['avg_price']) if pd.notna(row['avg_price']) else None
                volume = int(row['volume']) if pd.notna(row['volume']) else 0
                
                sql = """
                    INSERT INTO stock_prices 
                    (ticker, company_name, trade_date, open_price, high_price, 
                     low_price, close_price, avg_price, volume)
                    VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s)
                    ON DUPLICATE KEY UPDATE
                        open_price = VALUES(open_price),
                        high_price = VALUES(high_price),
                        low_price = VALUES(low_price),
                        close_price = VALUES(close_price),
                        avg_price = VALUES(avg_price),
                        volume = VALUES(volume)
                """
                
                values = (
                    row['ticker'],
                    row['company_name'],
                    row['trade_date'],
                    open_price,
                    high_price,
                    low_price,
                    close_price,
                    avg_price,
                    volume
                )
                
                cursor.execute(sql, values)
                saved_count += 1
                
                if saved_count % 50 == 0:
                    conn.commit()
                
            except Exception as e:
                error_count += 1
                continue
        
        conn.commit()
        cursor.close()
        
        return saved_count
        
    except Exception as e:
        return 0

def main():
    start_time = time.time()
    
    days_back = 50
    if len(sys.argv) > 1:
        try:
            days_back = int(sys.argv[1])
        except:
            pass
    
    try:
        conn = mysql.connector.connect(**MYSQL_CONFIG)
    except Error as e:
        return
    
    update_load_status(conn, 'pending', 0, days_back)
    
    total_records = 0
    successful = 0
    failed = 0
    
    for i, ticker in enumerate(TICKERS, 1):
        df = fetch_ticker_data(ticker, days_back=days_back)
        
        if df is not None:
            saved = save_ticker_to_mysql(conn, df, ticker)
            
            if saved > 0:
                total_records += saved
                successful += 1
            else:
                failed += 1
        else:
            failed += 1
        
        if i < len(TICKERS):
            time.sleep(1)
    
    if total_records > 0:
        update_load_status(conn, 'completed', total_records)
    else:
        update_load_status(conn, 'error', 0)
    
    conn.close()

if __name__ == "__main__":
    try:
        main()
    except:
        pass