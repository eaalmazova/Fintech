import numpy as np
import torch
import torch.nn as nn
import torch.optim as optim
from torch.utils.data import DataLoader, TensorDataset
from sklearn.preprocessing import MinMaxScaler
from scipy.ndimage import gaussian_filter1d
import os
import pickle
import warnings
warnings.filterwarnings('ignore')

class LSTMForecaster(nn.Module):
    def __init__(self, input_size=1, hidden_size=128, num_layers=2, output_size=1, dropout=0.3):
        super(LSTMForecaster, self).__init__()
        
        self.hidden_size = hidden_size
        self.num_layers = num_layers
        
        self.lstm = nn.LSTM(input_size=input_size, hidden_size=hidden_size, num_layers=num_layers, batch_first=True, dropout=dropout)
        
        self.dropout = nn.Dropout(dropout)
        self.fc1 = nn.Linear(hidden_size, 64)
        self.fc2 = nn.Linear(64, output_size)
        self.relu = nn.ReLU()
        
    def forward(self, x):
        out, _ = self.lstm(x)
        out = self.dropout(out[:, -1, :])
        out = self.relu(self.fc1(out))
        out = self.dropout(out)
        out = self.fc2(out)
        return out

class LSTMStockPredictor:
    def __init__(self, ticker, model_dir='lstm_models'):
        self.ticker = ticker
        self.model_dir = model_dir
        self.model = None
        self.scaler = None
        self.seq_len = 20
        self.device = torch.device('cuda' if torch.cuda.is_available() else 'cpu')
        
        os.makedirs(model_dir, exist_ok=True)
        self.model_path = f"{model_dir}/{ticker}_lstm_best.pth"
        self.scaler_path = f"{model_dir}/{ticker}_scaler_best.pkl"
    
    def prepare_data(self, prices, train_ratio=0.8):
        scaler = MinMaxScaler(feature_range=(-1, 1))
        prices_scaled = scaler.fit_transform(np.array(prices).reshape(-1, 1)).flatten()
        
        X, y = [], []
        for i in range(len(prices_scaled) - self.seq_len):
            X.append(prices_scaled[i:i+self.seq_len])
            y.append(prices_scaled[i+self.seq_len])
        
        X = np.array(X)
        y = np.array(y)
        
        split = int(len(X) * train_ratio)
        
        X_train = X[:split]
        y_train = y[:split]
        X_val = X[split:]
        y_val = y[split:]
        
        X_train = torch.FloatTensor(X_train).unsqueeze(-1)
        y_train = torch.FloatTensor(y_train).unsqueeze(-1)
        X_val = torch.FloatTensor(X_val).unsqueeze(-1)
        y_val = torch.FloatTensor(y_val).unsqueeze(-1)
        
        return {
            'X_train': X_train, 'y_train': y_train,
            'X_val': X_val, 'y_val': y_val,
            'scaler': scaler
        }
    
    def train(self, prices, epochs=150, batch_size=32, learning_rate=0.001):
        data = self.prepare_data(prices)
        self.scaler = data['scaler']
        
        self.model = LSTMForecaster(input_size=1, hidden_size=128, num_layers=2, output_size=1, dropout=0.3).to(self.device)
        
        criterion = nn.MSELoss()
        optimizer = optim.Adam(self.model.parameters(), lr=learning_rate, weight_decay=1e-5)
        scheduler = optim.lr_scheduler.StepLR(optimizer, step_size=30, gamma=0.5)
        
        train_dataset = TensorDataset(data['X_train'], data['y_train'])
        train_loader = DataLoader(train_dataset, batch_size=batch_size, shuffle=False)
        
        val_dataset = TensorDataset(data['X_val'], data['y_val'])
        val_loader = DataLoader(val_dataset, batch_size=batch_size, shuffle=False)
        
        best_val_loss = float('inf')
        patience_counter = 0
        patience = 30
        
        for epoch in range(epochs):
            self.model.train()
            train_loss = 0
            for batch_X, batch_y in train_loader:
                batch_X, batch_y = batch_X.to(self.device), batch_y.to(self.device)
                
                optimizer.zero_grad()
                outputs = self.model(batch_X)
                loss = criterion(outputs, batch_y)
                loss.backward()
                
                torch.nn.utils.clip_grad_norm_(self.model.parameters(), max_norm=1.0)
                
                optimizer.step()
                train_loss += loss.item()
            
            self.model.eval()
            val_loss = 0
            with torch.no_grad():
                for batch_X, batch_y in val_loader:
                    batch_X, batch_y = batch_X.to(self.device), batch_y.to(self.device)
                    outputs = self.model(batch_X)
                    loss = criterion(outputs, batch_y)
                    val_loss += loss.item()
            
            avg_train_loss = train_loss / len(train_loader)
            avg_val_loss = val_loss / len(val_loader)
            
            scheduler.step()
            
            if avg_val_loss < best_val_loss:
                best_val_loss = avg_val_loss
                torch.save(self.model.state_dict(), self.model_path)
                with open(self.scaler_path, 'wb') as f:
                    pickle.dump(self.scaler, f)
                patience_counter = 0
            else:
                patience_counter += 1
            
            if patience_counter >= patience:
                break
        
        self.load()
        return best_val_loss
    
    def load(self):
        if os.path.exists(self.model_path) and os.path.exists(self.scaler_path):
            self.model = LSTMForecaster(input_size=1, hidden_size=128, num_layers=2, output_size=1, dropout=0.3).to(self.device)
            self.model.load_state_dict(torch.load(self.model_path, map_location=self.device))
            with open(self.scaler_path, 'rb') as f:
                self.scaler = pickle.load(f)
            return True
        return False
    
    def predict(self, prices, steps=7):
        if self.model is None or self.scaler is None:
            if not self.load():
                self.train(prices)
        
        self.model.eval()
        
        last_sequence = prices[-self.seq_len:]
        last_scaled = self.scaler.transform(np.array(last_sequence).reshape(-1, 1)).flatten()
        
        current_seq = torch.FloatTensor(last_scaled).view(1, self.seq_len, 1).to(self.device)
        
        predictions = []
        
        with torch.no_grad():
            for _ in range(steps):
                next_pred = self.model(current_seq)
                pred_val = next_pred.cpu().numpy()[0, 0]
                predictions.append(pred_val)
                
                new_seq = torch.cat([current_seq[:, 1:, :].cpu(), torch.FloatTensor([[[pred_val]]])], dim=1)
                current_seq = new_seq.to(self.device)
        
        predictions = np.array(predictions).reshape(-1, 1)
        predictions = self.scaler.inverse_transform(predictions).flatten()
        
        predictions = gaussian_filter1d(predictions, sigma=1)
        
        return predictions
    
    def calculate_mse(self, prices, val_size=10):
        if len(prices) < self.seq_len + val_size:
            return 0
        
        train_prices = prices[:-val_size]
        val_prices = prices[-val_size:]
        
        if not self.load():
            self.train(train_prices)
        
        predictions = self.predict(train_prices, steps=val_size)
        
        mse = np.mean((val_prices - predictions) ** 2)
        return mse

def get_lstm_forecast(ticker, prices, steps=7):
    predictor = LSTMStockPredictor(ticker)
    
    if not predictor.load():
        predictor.train(prices)
    
    forecast = predictor.predict(prices, steps)
    
    mse = predictor.calculate_mse(prices)
    
    return forecast, mse